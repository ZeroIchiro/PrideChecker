#!/usr/bin/env python3
"""PrideChecker — Web-Installer-Volltest.

Ablauf (reproduzierbar, räumt sich selbst auf):
1.  Gesperrter Zustand prüfen (Config existiert → Installer zeigt nur Hinweis).
2.  config/config.php sichern; Test-Datenbank anlegen + Rechte für den
    Applikations-Benutzer; config/ temporär für den Webserver beschreibbar machen.
3.  Config entfernen → Installer-Formular laden → Installation gegen die
    Test-Datenbank ausführen (Formular-Flow inkl. CSRF).
4.  Verifizieren: neue config.php, Schema/Seeds/Admin-Konto in der Test-DB.
5.  Original-config wiederherstellen, Test-DB löschen, Gesundheit prüfen.

Nutzung: python3 tests/webinstaller_test.py [Basis-URL]
"""

import http.cookiejar
import os
import re
import shutil
import stat
import subprocess
import sys
import urllib.parse
import urllib.request
import urllib.error

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost/pridechecker").rstrip("/")
ROOT = "/var/www/html/pridechecker"
CONFIG = f"{ROOT}/config/config.php"
TEST_DB = "pridechecker_installtest"

PASSED, FAILED = [], []


def check(name, ok, detail=""):
    (PASSED if ok else FAILED).append(name)
    print(f"  {'PASS' if ok else 'FAIL'}  {name} {detail if not ok else ''}")


def sql(query):
    return subprocess.run(["mariadb", "-N"], input=query, capture_output=True, text=True)


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def get(self, path):
        try:
            r = self.opener.open(BASE + path, timeout=30)
            return r.getcode(), r.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace")

    def post(self, path, data):
        body = urllib.parse.urlencode(data).encode()
        req = urllib.request.Request(BASE + path, data=body, method="POST")
        req.add_header("Content-Type", "application/x-www-form-urlencoded")
        try:
            r = self.opener.open(req, timeout=60)
            return r.getcode(), r.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace")


def main():
    print(f"Basis-URL: {BASE}\n")

    original = open(CONFIG, "rb").read()
    cfg_text = original.decode()
    db_user = re.search(r"'user'\s*=>\s*'([^']+)'", cfg_text).group(1)
    db_pass = re.search(r"'pass'\s*=>\s*'([^']+)'", cfg_text).group(1)
    test_pass = "WebInstaller-Test-2026"

    browser = Client()

    # 1) Gesperrter Zustand
    code, body = browser.get("/install.php")
    check("Gesichert: Installer zeigt Sperrseite", code == 200 and "Bereits installiert" in body)

    # 2) Umgebung für den Test umbauen
    shutil.copy2(CONFIG, CONFIG + ".bak")
    r = sql(f"DROP DATABASE IF EXISTS {TEST_DB}; "
            f"CREATE DATABASE {TEST_DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; "
            f"GRANT ALL PRIVILEGES ON {TEST_DB}.* TO '{db_user}'@'localhost'; FLUSH PRIVILEGES;")
    check("Test-Datenbank angelegt", r.returncode == 0, r.stderr.strip())
    st = os.stat(f"{ROOT}/config")
    os.chown(f"{ROOT}/config", st.st_uid, 33)
    os.chmod(f"{ROOT}/config", 0o775)

    try:
        # 3) Config entfernen → Installer freischalten
        os.remove(CONFIG)
        code, body = browser.get("/install.php")
        check("Uninstalliert: Formular erscheint", code == 200 and "Installation starten" in body)
        csrf = re.search(r'name="csrf" value="([^"]+)"', body)
        check("Installer-CSRF vorhanden", csrf is not None)

        # 4) Installation gegen Test-DB ausführen
        code, body = browser.post("/install.php", {
            "csrf": csrf.group(1) if csrf else "",
            "db_host": "localhost",
            "db_name": TEST_DB,
            "db_user": db_user,
            "db_pass": db_pass,
            "create_db": "1",
            "admin_user": "admin",
            "admin_pass": test_pass,
        })
        check("Installation abgeschlossen (Erfolgsseite)",
              "Installation abgeschlossen" in body, body[:200])

        # 5) Verifikation
        check("Neue config/config.php geschrieben", os.path.isfile(CONFIG))
        newcfg = open(CONFIG).read() if os.path.isfile(CONFIG) else ""
        check("Config zeigt auf Test-DB", TEST_DB in newcfg)
        r = sql(f"SELECT COUNT(*) FROM {TEST_DB}.pc_users; "
                f"SELECT COUNT(*) FROM {TEST_DB}.pc_fields; "
                f"SELECT COUNT(*) FROM {TEST_DB}.pc_activities;")
        counts = [line for line in r.stdout.strip().splitlines()]
        check("Admin-Konto in Test-DB (1 Benutzer)", counts[:1] == ["1"], str(r.stdout))
        check("Standard-Bereiche gesät (10)", counts[1:2] == ["10"], str(r.stdout))
        check("Aktivitäten leer (0)", counts[2:3] == ["0"], str(r.stdout))
        r = sql(f"SELECT COUNT(*) FROM {TEST_DB}.pc_settings WHERE name='site_name'")
        check("Einstellungen gesät", r.stdout.strip() == "1")

        # 6) Installer jetzt gesperrt (frischer Client, neue Session)
        code, body = browser.get("/install.php")
        check("Nach Installation gesperrt", "Bereits installiert" in body)
    finally:
        # Wiederherstellung — immer, auch bei Fehlern
        if os.path.exists(CONFIG + ".bak"):
            shutil.copy2(CONFIG + ".bak", CONFIG)
            os.remove(CONFIG + ".bak")
        os.chmod(CONFIG, 0o640)
        os.chown(CONFIG, 1000, 33)
        st = os.stat(f"{ROOT}/config")
        os.chmod(f"{ROOT}/config", 0o755)
        os.chown(f"{ROOT}/config", st.st_uid if st.st_gid != 33 else st.st_uid, st.st_gid)
        sql(f"DROP DATABASE IF EXISTS {TEST_DB};")
        print("  Wiederhergestellt: config.php + config/-Rechte; Test-DB entfernt.")

    # 7) Gesundheit nach Wiederherstellung
    code, body = browser.get("/")
    check("Anwendung nach Wiederherstellung gesund", code == 200 and "Entdecke die Datenbank" in body)
    code, body = browser.get("/install.php")
    check("Installer wieder gesperrt", "Bereits installiert" in body)

    print(f"\nErgebnis: {len(PASSED)} bestanden, {len(FAILED)} fehlgeschlagen")
    if FAILED:
        for name in FAILED:
            print(f"  - {name}")
        sys.exit(1)


if __name__ == "__main__":
    main()
