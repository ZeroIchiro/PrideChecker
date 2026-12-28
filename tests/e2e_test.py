#!/usr/bin/env python3
"""PrideChecker — End-to-End-Tests gegen die laufende Installation.

Nutzung:  python3 tests/e2e_test.py [Basis-URL]
Standard: http://localhost/pridechecker

Die Tests erzeugen Test-Datensätze (Präfix „E2E-Test“) und entfernen sie
am Ende wieder aus der Datenbank. Kein Datenbestand desnutzers wird verändert.
"""

import http.cookiejar
import json
import re
import subprocess
import sys
import time
import urllib.parse
import urllib.request

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost/pridechecker").rstrip("/")
DB = ["mariadb", "-N", "-e"]

PASSED = []
FAILED = []


def check(name, condition, detail=""):
    if condition:
        PASSED.append(name)
        print(f"  PASS  {name}")
    else:
        FAILED.append(name)
        print(f"  FAIL  {name} {detail}")


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar)
        )

    def _url(self, path):
        if path.startswith(("http://", "https://")):
            return path
        parsed = urllib.parse.urlparse(BASE)
        base_path = parsed.path.rstrip("/")
        if path == base_path or path.startswith(base_path + "/"):
            return f"{parsed.scheme}://{parsed.netloc}{path}"
        return BASE + path  # app-relativ ("/" = Anwendungsroot)

    def get(self, path):
        return self._request("GET", path)

    def post(self, path, data):
        return self._request("POST", path, data)

    def _request(self, method, path, data=None):
        url = self._url(path)
        body = urllib.parse.urlencode(data).encode() if data else None
        req = urllib.request.Request(url, data=body, method=method)
        req.add_header("Content-Type", "application/x-www-form-urlencoded")
        try:
            resp = self.opener.open(req, timeout=30)
            return resp.getcode(), resp.geturl(), resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, e.geturl(), e.read().decode("utf-8", "replace")

    def csrf_from(self, html):
        m = re.search(r'name="pc_csrf" value="([^"]+)"', html)
        return m.group(1) if m else None


def sql(query):
    r = subprocess.run(DB + [query], capture_output=True, text=True)
    return r.stdout.strip(), r.stderr.strip()


def admin_credentials():
    raw = open("/var/www/html/pridechecker/config/config.php", encoding="utf-8").read()
    user = re.search(r"'admin_user'\s*=>\s*'([^']+)'", raw).group(1)
    password = re.search(r"'admin_pass'\s*=>\s*'([^']+)'", raw).group(1)
    return user, password


def main():
    print(f"Basis-URL: {BASE}\n")

    # Saubere Ausgangslage: Test-Reste früherer Läufe entfernen (Präfix E2E).
    for c in [
        "DELETE FROM pridechecker.pc_submissions WHERE subject_label LIKE 'E2E%' OR sender_name='E2E Bot'",
        "DELETE FROM pridechecker.pc_login_attempts WHERE username LIKE 'e2e%'",
        "DELETE FROM pridechecker.pc_persons WHERE name LIKE 'E2E%'",
        "DELETE FROM pridechecker.pc_organisations WHERE name LIKE 'E2E%'",
        "DELETE FROM pridechecker.pc_activities WHERE title LIKE 'E2E%'",
        "DELETE FROM pridechecker.pc_sources WHERE title LIKE 'E2E%'",
    ]:
        sql(c)

    browser = Client()

    print("— Öffentliche Seiten —")
    for path in ["/", "/datenbank", "/organisationen", "/methodik", "/ueber-uns",
                 "/suche", "/hinweis-einreichen", "/korrektur-melden",
                 "/datenschutz", "/impressum", "/robots.txt"]:
        code, _, _ = browser.get(path)
        check(f"GET {path} → 200", code == 200, f"(got {code})")

    code, _, _ = browser.get("/person/gibt-es-nicht")
    check("Unbekannte Person → 404", code == 404, f"(got {code})")

    print("\n— Admin-Schutz —")
    code, url, _ = browser.get("/admin")
    check("/admin ohne Login → Redirect zum Login", code == 200 and "/admin/login" in url, f"(code {code}, url {url})")

    code, _, body = browser.get("/admin/login")
    token = browser.csrf_from(body)
    check("Login-Formular enthält CSRF-Feld", token is not None)

    code, _, body = browser.post("/admin/login", {"username": "falsch", "password": "falsch", "pc_csrf": token})
    check("Falsche Zugangsdaten → Fehlermeldung", code == 200 and "Anmeldung fehlgeschlagen" in body)

    print("\n— Login —")
    user, password = admin_credentials()
    code, url, _ = browser.post("/admin/login", {"username": user, "password": password, "pc_csrf": token})
    check("Login erfolgreich", code == 200 and url.endswith("/admin"), f"(url {url})")
    code, _, body = browser.get("/admin")
    check("Dashboard sichtbar", code == 200 and "Übersicht" in body)

    # ---------- Person anlegen (mit XSS-Probe im Namen) ----------
    print("\n— CRUD: Person —")
    code, _, formHtml = browser.get("/admin/person/neu")
    token = browser.csrf_from(formHtml)
    # Anlegen über den echten Formular-Pfad: Action aus dem Formular lesen,
    # damit ein POST auf eine GET-only-Route sofort auffällt.
    m_action = re.search(r'<form method="post" action="([^"]+)" class="admin-form">', formHtml)
    check("Anlegen-Formular postet nicht auf /neu", m_action is not None and not m_action.group(1).endswith("/neu"),
          f"(action={m_action.group(1) if m_action else '?'})")
    xss_name = "E2E-Test <script>alert(1)</script>"
    code, url, body = browser.post(m_action.group(1) if m_action else "/admin/person", {
        "pc_csrf": token, "name": xss_name,
        "stage_name": "E2E Alias", "description": "E2E-Testbeschreibung der Person.",
        "works": "Testwerk A\nTestwerk B", "image_url": "",
        "public_note": "", "internal_note": "",
        "field_ids[]": "1", "pc_org_picker": "", "stance": "pro",
    })
    person_url = url
    m = re.search(r"/admin/person/(\d+)$", url)
    person_id = m.group(1) if m else None
    check("Person angelegt (Redirect in Bearbeitungsansicht)", person_id is not None, f"(url {url})")

    code, _, body = browser.get(f"/admin/person/{person_id}")
    check("Entwurf: Button „Zur Prüfung einreichen“ vorhanden", "Zur Prüfung einreichen" in body)
    check("Entwurf im Admin sichtbar", "E2E-Test" in body)

    # Entwurf darf öffentlich nicht erscheinen
    code, _, body = browser.get("/datenbank")
    check("Entwurf nicht in öffentlicher Liste", "E2E-Test" not in body)
    code, _, body = browser.get("/api/search?q=E2E&typ=person")
    data = json.loads(body)
    check("Entwurf nicht in Such-API", data["total"] == 0)

    # Slug für Umlaute prüfen (Zweitdatensatz)
    code, url, _ = browser.post("/admin/person", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/person/neu")[2]),
        "name": "E2E Müller-Lüdenscheidt", "description": "Umlaut-Slug-Test.",
        "field_ids[]": "", "pc_org_picker": "", "stance": "pro",
    })
    m = re.search(r"/admin/person/(\d+)$", url)
    umlaut_id = m.group(1)
    slug, _ = sql(f"SELECT slug FROM pridechecker.pc_persons WHERE id={umlaut_id}")
    check("Umlaut-Slug korrekt", slug == "e2e-mueller-luedenscheidt", f"(slug={slug!r})")

    # XSS-Escaping nach Freigabe
    sql(f"UPDATE pridechecker.pc_persons SET review_status='published', last_reviewed_at=NOW() WHERE id={person_id}")
    code, _, body = browser.get("/person/e2e-test-script-alert-1-script")
    check("Freigegebene Person öffentlich sichtbar", code == 200 and "E2E-Test" in body)
    check("XSS escaped (kein rohes <script>)", "<script>alert(1)" not in body and "&lt;script&gt;" in body)
    check("Haltungs-Badge Pro (grün) sichtbar", "badge-stance-pro" in body and ">Pro</span>" in body)

    print("\n— CRUD: Quelle + Aktivität + Workflow —")
    # Quelle anlegen
    code, url, _ = browser.post("/admin/source", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/source/neu")[2]),
        "title": "E2E-Testquelle", "url": "https://example.org/e2e",
        "publisher": "Test Verlag", "author": "", "published_at": "2026-01-15",
        "retrieved_at": "2026-12-28", "archive_url": "", "source_type": "press",
    })
    source_id = re.search(r"/admin/source/(\d+)$", url).group(1)
    check("Quelle angelegt", source_id is not None)

    # URL-Validierung: javascript: muss abgelehnt werden
    code, _, body = browser.post("/admin/source", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/source/neu")[2]),
        "title": "E2E Bad URL", "url": "javascript:alert(1)", "source_type": "other",
    })
    check("javascript:-URL abgelehnt", "absolute URL" in body, "(keine Validierungsfehlermeldung)")

    # Aktivität funding OHNE Quelle → Freigabe muss blockiert werden
    code, url, _ = browser.post("/admin/activity", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/activity/neu")[2]),
        "title": "E2E-Finanzierung", "category": "funding", "event_date": "2026-03-01",
        "description": "Unterstützung laut Beleg.", "context": "",
        "person_ids[]": person_id, "organisation_ids[]": "", "source_ids[]": "",
        "public_note": "", "internal_note": "", "stance": "anti",
    })
    activity_id = re.search(r"/admin/activity/(\d+)$", url).group(1)
    check("Aktivität angelegt", activity_id is not None)

    # Quelle freigeben (Workflow: draft → in_review → published)
    code, _, _ = browser.post(f"/admin/source/{source_id}/status", {"pc_csrf": browser.csrf_from(browser.get(f"/admin/source/{source_id}")[2]), "ziel": "in_review", "notiz": ""})
    code, _, _ = browser.post(f"/admin/source/{source_id}/status", {"pc_csrf": browser.csrf_from(browser.get(f"/admin/source/{source_id}")[2]), "ziel": "published", "notiz": ""})
    check("Quelle freigegeben (Workflow)", pc_status_is(browser.get(f"/admin/source/{source_id}")[2], "Freigegeben"))

    # Workflow: draft → in_review, dann Freigabe ohne Quelle → blockiert
    code, _, body = browser.get(f"/admin/activity/{activity_id}")
    token = browser.csrf_from(body)
    code, _, body = browser.post(f"/admin/activity/{activity_id}/status", {"pc_csrf": token, "ziel": "in_review", "notiz": ""})
    check("Entwurf → In Prüfung erfolgreich", pc_status_is(browser.get(f"/admin/activity/{activity_id}")[2], "In Prüfung"))

    code, _, body = browser.get(f"/admin/activity/{activity_id}")
    token = browser.csrf_from(body)
    code, _, body = browser.post(f"/admin/activity/{activity_id}/status", {"pc_csrf": token, "ziel": "published", "notiz": ""})
    check("Freigabe ohne Quelle blockiert", "Freigabe blockiert" in body)

    # Quelle verknüpfen (Update) und erneut freigeben
    code, _, body = browser.post(f"/admin/activity/{activity_id}", {
        "pc_csrf": browser.csrf_from(browser.get(f"/admin/activity/{activity_id}")[2]),
        "title": "E2E-Finanzierung", "category": "funding", "event_date": "2026-03-01",
        "description": "Unterstützung laut Beleg.", "context": "Kontext",
        "person_ids[]": person_id, "source_ids[]": source_id,
        "public_note": "", "internal_note": "", "stance": "anti",
    })
    code, _, body = browser.get(f"/admin/activity/{activity_id}")
    token = browser.csrf_from(body)
    code, _, body = browser.post(f"/admin/activity/{activity_id}/status", {"pc_csrf": token, "ziel": "published", "notiz": ""})
    code, _, body = browser.get(f"/admin/activity/{activity_id}")
    check("Freigabe mit Quelle erfolgreich", pc_status_is(body, "Freigegeben"))
    slug, _ = sql(f"SELECT slug FROM pridechecker.pc_activities WHERE id={activity_id}")
    code, _, body = browser.get(f"/aktivitaet/{slug}")
    check("Aktivität öffentlich sichtbar", code == 200 and "E2E-Finanzierung" in body)
    check("Haltungs-Badge Anti (rot) sichtbar", "badge-stance-anti" in body)
    check("Quelle auf Aktivitätsseite", "E2E-Testquelle" in body)
    check("Aktivität verlinkt Person", "/person/e2e-test-script-alert-1-script" in body)

    # Person verlinkt Aktivität + Quelle
    code, _, body = browser.get("/person/e2e-test-script-alert-1-script")
    check("Person listet Aktivität", "E2E-Finanzierung" in body)
    check("Person listet Quelle", "E2E-Testquelle" in body)

    print("\n— Suche —")
    code, _, body = browser.get("/api/search?q=E2E&typ=person")
    data = json.loads(body)
    check("Such-API findet freigegebene Person", data["total"] >= 1)
    check("Such-API liefert nur Felder ohne interne Notizen",
          all("internal_note" not in json.dumps(item) for item in data["items"]))

    code, _, body = browser.get("/api/search?q=E2E&typ=person&haltung=pro")
    data_pro = json.loads(body)
    check("Such-API Filter haltung=pro findet Person", data_pro["total"] >= 1)
    code, _, body = browser.get("/api/search?q=E2E&typ=person&haltung=anti")
    check("Such-API Filter haltung=anti findet sie nicht", json.loads(body)["total"] == 0)
    code, _, body = browser.get("/datenbank?haltung=pro&q=E2E")
    check("Liste Filter haltung=pro", "E2E-Test" in body)
    code, _, body = browser.get("/datenbank?haltung=anti")
    check("Liste Filter haltung=anti ohne Treffer", "E2E-Test" not in body)

    code, _, body = browser.get("/suche?q=E2E-Finanzierung&typ=activity")
    check("Suchseite findet Aktivität", 'aktivitaet/e2e-finanzierung' in body)

    print("\n— Formulare: Hinweis/Korrektur + Spamschutz —")
    code, _, body = browser.get("/hinweis-einreichen")
    token = browser.csrf_from(body)
    opened = re.search(r'name="pc_opened_at" value="(\d+)"', body).group(1)

    # Zeitfalle: sofortiges Absenden (< 3 s) muss abgewiesen werden
    code, _, body = browser.post("/hinweis-einreichen", {
        "pc_csrf": token, "pc_opened_at": opened, "pc_website": "",
        "subject_label": "E2E Sofort", "message": "x" * 40, "sender_name": "", "sender_email": "",
    })
    check("Zeitfalle blockiert Bot-Posts", "konnte nicht angenommen" in body)

    time.sleep(3)
    for i in range(1, 4):
        code, url, _ = browser.post("/hinweis-einreichen", {
            "pc_csrf": browser.csrf_from(browser.get("/hinweis-einreichen")[2]),
            "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
            "subject_label": f"E2E-Hinweis {i}", "message": "Belegter Hinweis für den Testlauf.", "stance": "pro",
            "sender_name": "E2E Bot", "sender_email": "e2e@example.org",
        })
        check(f"Hinweis {i} angenommen (Rate-Limit 3/h)", "gesendet=1" in url, f"(url {url})")

    code, _, body = browser.post("/hinweis-einreichen", {
        "pc_csrf": browser.csrf_from(browser.get("/hinweis-einreichen")[2]),
        "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
        "subject_label": "E2E vierter", "message": "Sollte am Rate-Limit scheitern.",
        "sender_name": "", "sender_email": "",
    })
    check("4. Hinweis abgewiesen (Rate-Limit)", "konnte nicht angenommen" in body)

    # Honeypot
    browser2 = Client()
    browser2.get("/korrektur-melden")
    code, _, body = browser2.post("/korrektur-melden", {
        "pc_csrf": browser2.csrf_from(browser2.get("/korrektur-melden")[2]),
        "pc_opened_at": str(int(time.time()) - 10), "pc_website": "http://spam.example",
        "subject_label": "E2E Honeypot", "message": "Honeypot-Test mit ausreichend Text.",
        "sender_name": "", "sender_email": "",
    })
    check("Honeypot blockiert", "konnte nicht angenommen" in body)

    count, _ = sql("SELECT COUNT(*) FROM pridechecker.pc_submissions WHERE subject_label LIKE 'E2E%' AND stance='pro'")
    check("Meldungen mit Haltung Pro gespeichert", count == "3", f"(got {count})")
    count, _ = sql("SELECT COUNT(*) FROM pridechecker.pc_submissions WHERE subject_label LIKE 'E2E%'")
    check("3 Hinweise in Datenbank", count == "3", f"(got {count})")

    print("\n— CSRF —")
    code, _, body = browser.post("/hinweis-einreichen", {
        "pc_csrf": "falsch", "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
        "subject_label": "E2E CSRF", "message": "Muss am CSRF-Token scheitern.",
    })
    check("POST ohne gültiges CSRF → 403", code == 403, f"(got {code})")

    print("\n— Logout —")
    code, _, _ = browser.post("/admin/logout", {"pc_csrf": browser.csrf_from(browser.get("/admin")[2])})
    code, url, _ = browser.get("/admin")
    check("Abgemeldet: /admin wieder geschützt", "/admin/login" in url)

    print("\n— Login-Sperrschutz (Datenbankebene) —")
    browser3 = Client()
    for _ in range(5):
        browser3.post("/admin/login", {
            "username": "e2e-sperr-test", "password": "falsch",
            "pc_csrf": browser3.csrf_from(browser3.get("/admin/login")[2]),
        })
    count, _ = sql("SELECT COUNT(*) FROM pridechecker.pc_login_attempts WHERE username='e2e-sperr-test'")
    check("5 Fehlversuche protokolliert", count == "5", f"(got {count})")

    print("\n— Web-Installer (Sperrzustand) —")
    code, _, body = browser.get("/install.php")
    check("Installer gesperrt (bereits installiert)", code == 200 and "Bereits installiert" in body)

    print("\n— Auto-Updater —")
    code, _, body = browser.get("/admin/login")
    token = browser.csrf_from(body)
    user, password = admin_credentials()
    browser.post("/admin/login", {"username": user, "password": password, "pc_csrf": token, "return_to": ""})
    code, _, body = browser.get("/admin/einstellungen")
    check("Einstellungen: Update-Sektion vorhanden", "Aktualisierungen" in body and "Jetzt prüfen" in body)
    token = browser.csrf_from(body)
    code, _, body = browser.post("/admin/updates/check", {"pc_csrf": token})
    check("Update-Prüfung läuft (Gitea erreicht)", "Prüfung abgeschlossen" in body)
    code, _, _ = browser.post("/admin/logout", {"pc_csrf": browser.csrf_from(browser.get("/admin")[2])})

    print("\n— i18n (Sprachumschalter) —")
    code, _, body = browser.get("/?lang=en")
    check("EN: Startseite übersetzt + lang-Attribut",
          "Explore the database" in body and '<html lang="en">' in body)
    code, _, body = browser.get("/datenbank")
    check("EN: Session hält Sprachwahl", "people</p>" in body)
    code, _, body = browser.get("/admin/login")
    check("EN: Admin-Login übersetzt", "Sign in" in body and "Username" in body)
    code, _, body = browser.get("/?lang=de")
    check("Rückwechsel zu DE", "Entdecke die Datenbank" in body and '<html lang="de">' in body)

    # ---------- Aufräumen ----------
    print("\n— Testdaten aufräumen —")
    cleanup = [
        "DELETE FROM pridechecker.pc_submissions WHERE subject_label LIKE 'E2E%' OR sender_name='E2E Bot'",
        "DELETE FROM pridechecker.pc_login_attempts WHERE username LIKE 'e2e%' OR username='falsch'",
        "DELETE FROM pridechecker.pc_persons WHERE name LIKE 'E2E%'",
        "DELETE FROM pridechecker.pc_organisations WHERE name LIKE 'E2E%'",
        "DELETE FROM pridechecker.pc_activities WHERE title LIKE 'E2E%'",
        "DELETE FROM pridechecker.pc_sources WHERE title LIKE 'E2E%'",
    ]
    for c in cleanup:
        sql(c)
    print("  Test-Datensätze entfernt.")

    print(f"\nErgebnis: {len(PASSED)} bestanden, {len(FAILED)} fehlgeschlagen")
    if FAILED:
        print("Fehlgeschlagen:")
        for name in FAILED:
            print(f"  - {name}")
        sys.exit(1)


def pc_status_is(body, label):
    return f">{label}</span>" in body or f">{label}<" in body


if __name__ == "__main__":
    main()
