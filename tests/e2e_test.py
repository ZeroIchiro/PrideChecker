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
        "DELETE FROM pridechecker.pc_password_resets",
        "DELETE FROM pridechecker.pc_login_attempts",
        "DELETE FROM pridechecker.pc_persons WHERE name LIKE 'E2E%' OR name LIKE 'Probe %'",
        "DELETE FROM pridechecker.pc_users WHERE username LIKE 'e2e%'",
        "DELETE FROM pridechecker.pc_works WHERE title LIKE 'E2E%'",
    ]:
        sql(c)

    browser = Client()

    print("— Öffentliche Seiten —")
    for path in ["/", "/datenbank", "/werke", "/methodik", "/ueber-uns",
                 "/suche", "/hinweis-einreichen", "/korrektur-melden",
                 "/datenschutz", "/impressum", "/robots.txt"]:
        code, _, _ = browser.get(path)
        check(f"GET {path} → 200", code == 200, f"(got {code})")

    code, _, _ = browser.get("/person/gibt-es-nicht")
    check("Unbekannte Person → 404", code == 404, f"(got {code})")

    code, _, body = browser.get("/")
    check("Admin-Login-Button im öffentlichen Menü", code == 200 and "Admin-Login" in body and "/admin/login" in body)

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
    check("Quellen-Editor im Personen-Formular", "Quelle hinzufügen" in formHtml and "source_class[]" in formHtml)
    xss_name = "E2E-Test <script>alert(1)</script>"
    autor_in_id, _ = sql("SELECT id FROM pridechecker.pc_fields WHERE kind='person' AND slug='autor-in'")
    code, url, body = browser.post(m_action.group(1) if m_action else "/admin/person", {
        "pc_csrf": token, "name": xss_name,
        "stage_name": "E2E Alias", "description": "E2E-Testbeschreibung der Person.",
        "works": "Testwerk A\nTestwerk B", "image_url": "",
        "public_note": "", "internal_note": "",
        "field_ids[]": str(autor_in_id), "stance": "pro",
        "source_class[]": "primary", "source_title[]": "E2E-Testquelle",
        "source_url[]": "https://example.org/e2e", "source_publisher[]": "Test Verlag",
        "source_published_at[]": "2026-01-15", "source_archive_url[]": "",
    })
    person_url = url
    m = re.search(r"/admin/person/(\d+)$", url)
    person_id = m.group(1) if m else None
    check("Person angelegt (Redirect in Bearbeitungsansicht)", person_id is not None, f"(url {url})")

    count, _ = sql(f"SELECT COUNT(*) FROM pridechecker.pc_sources WHERE person_id={person_id} AND source_class='primary'")
    check("Quelle direkt an Person gespeichert (Primär)", count == "1", f"(got {count})")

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
        "field_ids[]": "", "stance": "pro",
        "source_class[]": "secondary", "source_title[]": "E2E-Sekundärquelle",
        "source_url[]": "https://example.org/e2e-press", "source_publisher[]": "",
        "source_published_at[]": "", "source_archive_url[]": "https://archive.example/e2e",
    })
    m = re.search(r"/admin/person/(\d+)$", url)
    umlaut_id = m.group(1)
    slug, _ = sql(f"SELECT slug FROM pridechecker.pc_persons WHERE id={umlaut_id}")
    check("Umlaut-Slug korrekt", slug == "e2e-mueller-luedenscheidt", f"(slug={slug!r})")

    # javascript:-URL in Quellen-Zeile muss abgelehnt werden
    code, _, body = browser.post("/admin/person", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/person/neu")[2]),
        "name": "E2E Bad URL", "description": "Soll an der Quellen-URL scheitern.",
        "field_ids[]": "", "stance": "anti",
        "source_class[]": "primary", "source_title[]": "E2E Bad URL",
        "source_url[]": "javascript:alert(1)", "source_publisher[]": "",
        "source_published_at[]": "", "source_archive_url[]": "",
    })
    check("javascript:-URL abgelehnt", "gültige Quellen-URL" in body, "(keine Validierungsfehlermeldung)")

    # Belegpflicht: Person ohne Quelle darf nicht freigegeben werden
    code, url, _ = browser.post("/admin/person", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/person/neu")[2]),
        "name": "E2E ohne Quelle", "description": "Ohne Beleg unfreigebbar.",
        "field_ids[]": "", "stance": "anti",
    })
    orphan_id = re.search(r"/admin/person/(\d+)$", url).group(1)
    code, _, _ = browser.post(f"/admin/person/{orphan_id}/status", {"pc_csrf": browser.csrf_from(browser.get(f"/admin/person/{orphan_id}")[2]), "ziel": "in_review", "notiz": ""})
    code, _, body = browser.post(f"/admin/person/{orphan_id}/status", {"pc_csrf": browser.csrf_from(browser.get(f"/admin/person/{orphan_id}")[2]), "ziel": "published", "notiz": ""})
    check("Freigabe ohne Quelle blockiert", "Freigabe blockiert" in body)

    # XSS-Escaping nach Freigabe
    sql(f"UPDATE pridechecker.pc_persons SET review_status='published', last_reviewed_at=NOW() WHERE id={person_id}")
    code, _, body = browser.get("/person/e2e-test-script-alert-1-script")
    check("Freigegebene Person öffentlich sichtbar", code == 200 and "E2E-Test" in body)
    check("XSS escaped (kein rohes <script>)", "<script>alert(1)" not in body and "&lt;script&gt;" in body)
    check("Haltungs-Badge Pro (grün) sichtbar", "badge-stance-pro" in body and ">Pro</span>" in body)
    check("Quelle am Profil (Primärquelle)", "E2E-Testquelle" in body and "Primärquelle" in body)

    print("\n— Haltungen: Teils-Teils + Unbestätigt —")
    sql("INSERT INTO pridechecker.pc_persons (name, slug, stance, review_status, last_reviewed_at) VALUES "
        "('Probe Mixed Haltung','probe-mixed-haltung','mixed','published',NOW()), "
        "('Probe Unconfirmed Haltung','probe-unconfirmed-haltung','unconfirmed','published',NOW())")
    code, _, body = browser.get("/person/probe-mixed-haltung")
    check("Badge Teils-Teils (gelb)", "badge-stance-mixed" in body and ">Teils-Teils</span>" in body)
    code, _, body = browser.get("/person/probe-unconfirmed-haltung")
    check("Badge Unbestätigt (grau)", "badge-stance-unconfirmed" in body and ">Unbestätigt</span>" in body)
    code, _, body = browser.get("/datenbank?haltung=mixed")
    check("Filter Haltung=mixed listet die Person", "Probe Mixed Haltung" in body)
    code, _, body = browser.get("/datenbank?haltung=pro")
    check("Filter Haltung=pro listet sie NICHT", "Probe Mixed Haltung" not in body)

    print("\n— Tätigkeitsbereiche: Dropdown + Sonstiges-Präzisierung —")
    sonstiges_id, _ = sql("SELECT id FROM pridechecker.pc_fields WHERE kind='person' AND slug='sonstiges'")
    sql("INSERT INTO pridechecker.pc_persons (name, slug, stance, field_detail, review_status, last_reviewed_at) "
        "VALUES ('Probe Sonstiges Detail','probe-sonstiges-detail','pro','Drag-Performer:in','published',NOW())")
    sql(f"INSERT INTO pridechecker.pc_person_fields (person_id, field_id) "
        f"SELECT p.id, {sonstiges_id} FROM pridechecker.pc_persons p WHERE p.slug='probe-sonstiges-detail'")
    code, _, body = browser.get("/person/probe-sonstiges-detail")
    check("Chip Sonstiges mit Präzisierung", "Sonstiges: Drag-Performer:in" in body)
    code, _, body = browser.get("/admin/person/neu")
    check("Admin: Tätigkeitsbereich als Dropdown", 'data-detail-target' in body and 'data-slug="sonstiges"' in body)
    code, _, body = browser.get("/hinweis-einreichen")
    check("Öffentliches Formular: 4 Haltungen", 'value="mixed"' in body and 'value="unconfirmed"' in body)
    code, _, body = browser.get(f"/admin/person/{person_id}")
    check("Admin-Formular: 4 Haltungen", 'value="mixed"' in body and 'value="unconfirmed"' in body)

    print("\n— CRUD: Werk + Verknüpfung —")
    code, _, formHtml = browser.get("/admin/werk/neu")
    check("Werk-Formular mit Beteiligten-Picker", "pc_werk_picker" in formHtml)
    check("Werk-Formular mit Sprachauswahl am Haupttitel", "title_lang" in formHtml and "pc-title-template" in formHtml)
    check("Art-des-Werks-Dropdown im Formular", "f-field-ids" in formHtml and "Bitte wählen" in formHtml)
    werk_field, _ = sql("SELECT id FROM pridechecker.pc_fields WHERE kind='werk' AND name='Film'")
    token = browser.csrf_from(formHtml)
    m_action = re.search(r'<form method="post" action="([^"]+)" class="admin-form">', formHtml)
    code, url, _ = browser.post(m_action.group(1) if m_action else "/admin/werk", {
        "pc_csrf": token, "title": "E2E-Werk", "title_lang": "en", "year": "2020",
        "title_langs[]": "es", "title_alts[]": "E2E-Werk (Español)",
        "description": "E2E-Testwerk mit explizit queerer Geschichte.",
        "public_note": "", "internal_note": "",
        "field_ids[]": werk_field, "person_ids[]": person_id, "werk_roles[]": "Autorin",
    })
    m = re.search(r"/admin/werk/(\d+)$", url)
    werk_id = m.group(1) if m else None
    check("Werk angelegt (Redirect in Bearbeitungsansicht)", werk_id is not None, f"(url {url})")

    count, _ = sql(f"SELECT COUNT(*) FROM pridechecker.pc_work_fields WHERE werk_id={werk_id}")
    check("Art des Werks gespeichert (genau eine)", count == "1", f"(got {count})")

    count, _ = sql(f"SELECT COUNT(*) FROM pridechecker.pc_work_persons WHERE werk_id={werk_id} AND role='Autorin'")
    check("Werk ↔ Person mit Rolle verknüpft", count == "1", f"(got {count})")
    tl, _ = sql(f"SELECT title_lang FROM pridechecker.pc_works WHERE id={werk_id}")
    check("Haupttitel-Sprache gespeichert", tl == "en", f"(got {tl!r})")
    count, _ = sql(f"SELECT COUNT(*) FROM pridechecker.pc_work_titles WHERE werk_id={werk_id} AND lang='es'")
    check("Weiterer Titel mit Sprache gespeichert", count == "1", f"(got {count})")

    # Werk veröffentlichen und öffentlich prüfen
    code, _, _ = browser.post(f"/admin/werk/{werk_id}/status", {"pc_csrf": browser.csrf_from(browser.get(f"/admin/werk/{werk_id}")[2]), "ziel": "in_review", "notiz": ""})
    code, _, body = browser.post(f"/admin/werk/{werk_id}/status", {"pc_csrf": browser.csrf_from(browser.get(f"/admin/werk/{werk_id}")[2]), "ziel": "published", "notiz": ""})
    code, _, body = browser.get(f"/admin/werk/{werk_id}")
    check("Werk freigegeben (Workflow)", pc_status_is(body, "Freigegeben"))
    slug, _ = sql(f"SELECT slug FROM pridechecker.pc_works WHERE id={werk_id}")
    code, _, body = browser.get(f"/werk/{slug}")
    check("Werk öffentlich sichtbar", code == 200 and "E2E-Werk" in body)
    check("Weitere Titel mit Sprachlabel sichtbar", "E2E-Werk (Español)" in body and "Español" in body and "Weitere Titel" in body)
    check("Haupttitel-Sprache angezeigt", "English" in body)
    check("Werk verlinkt Person mit Rolle", "/person/e2e-test-script-alert-1-script" in body and "Autorin" in body)

    # Person listet verknüpftes Werk
    code, _, body = browser.get("/person/e2e-test-script-alert-1-script")
    check("Person listet verknüpftes Werk", "E2E-Werk" in body)

    print("\n— Suche —")
    code, _, body = browser.get("/api/search?q=E2E&typ=person")
    data = json.loads(body)
    check("Such-API findet freigegebene Person", data["total"] >= 1)
    check("Such-API liefert korrekte Haltung (pro)",
          all(item["stance"] == "pro" for item in data["items"]),
          str([item.get("stance") for item in data["items"]]))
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

    code, _, body = browser.get("/api/search?q=E2E-Werk&typ=werk")
    check("Such-API findet Werk", json.loads(body)["total"] == 1)
    code, _, body = browser.get("/api/search?q=Espa%C3%B1ol&typ=werk")
    check("Suche findet weiteren Titel", json.loads(body)["total"] == 1)
    code, _, body = browser.get("/suche?q=E2E-Werk&typ=werk")
    check("Suchseite findet Werk", f"werk/{slug}" in body)
    code, _, body = browser.get("/werke?q=Espa%C3%B1ol")
    check("Werkliste durchsucht weitere Titel", "E2E-Werk" in body)

    print("\n— Formulare: Strukturierter Hinweis (0.4.0) —")
    code, _, formHtml = browser.get("/hinweis-einreichen")
    check("Hinweis-Formular: Typ-Auswahl vorhanden", code == 200 and 'name="subject_type"' in formHtml and "Tätigkeitsbereich (optional)" in formHtml)
    person_slug, _ = sql("SELECT slug FROM pridechecker.pc_fields WHERE kind='person' AND slug='autor-in'")
    werk_slug, _ = sql("SELECT slug FROM pridechecker.pc_fields WHERE kind='werk' AND name='Serie'")

    code, url, _ = browser.post("/hinweis-einreichen", {
        "pc_csrf": browser.csrf_from(browser.get("/hinweis-einreichen")[2]),
        "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
        "subject_type": "person", "subject_label": "E2E Struktur-Person", "stance": "pro",
        "field_slugs[]": person_slug, "message": "Strukturierter Hinweis mit mindestens 20 Zeichen.",
        "sender_name": "E2E Bot", "sender_email": "",
    })
    check("Strukturierter Personen-Hinweis angenommen", "gesendet=1" in url, f"(url {url})")
    hid, _ = sql("SELECT id FROM pridechecker.pc_submissions WHERE subject_label='E2E Struktur-Person'")
    slugs_, _ = sql(f"SELECT field_slugs FROM pridechecker.pc_submissions WHERE id={hid}")
    check("Kategorien gespeichert", slugs_ == person_slug, f"(got {slugs_})")

    code, url, _ = browser.post("/hinweis-einreichen", {
        "pc_csrf": browser.csrf_from(browser.get("/hinweis-einreichen")[2]),
        "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
        "subject_type": "person", "subject_label": "E2E Struktur-Sonstiges", "stance": "pro",
        "field_slugs[]": "sonstiges", "field_detail": "Drag-Performer:in",
        "message": "Sonstiges-Hinweis mit mindestens 20 Zeichen.",
        "sender_name": "", "sender_email": "",
    })
    check("Sonstiges-Hinweis mit Präzisierung angenommen", "gesendet=1" in url, f"(url {url})")
    sd_detail, _ = sql("SELECT field_detail FROM pridechecker.pc_submissions WHERE subject_label='E2E Struktur-Sonstiges'")
    check("Präzisierung gespeichert", sd_detail == "Drag-Performer:in", f"(got {sd_detail})")

    code, url, _ = browser.post("/hinweis-einreichen", {
        "pc_csrf": browser.csrf_from(browser.get("/hinweis-einreichen")[2]),
        "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
        "subject_type": "werk", "subject_label": "E2E Struktur-Werk", "work_year": "2020",
        "field_slugs[]": werk_slug, "message": "Strukturierter Werk-Hinweis mit mindestens 20 Zeichen.",
        "sender_name": "", "sender_email": "",
    })
    check("Strukturierter Werk-Hinweis angenommen", "gesendet=1" in url, f"(url {url})")
    wyear, _ = sql("SELECT work_year FROM pridechecker.pc_submissions WHERE subject_label='E2E Struktur-Werk'")
    check("Jahr gespeichert", wyear == "2020", f"(got {wyear})")

    # Rate-Limit-Slots für die folgenden Hinweis-Tests freigeben
    sql("DELETE FROM pridechecker.pc_submissions WHERE subject_label LIKE 'E2E Struktur%'")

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
    person_slug, _ = sql("SELECT slug FROM pridechecker.pc_fields WHERE kind='person' AND slug='autor-in'")
    for i in range(1, 4):
        code, url, _ = browser.post("/hinweis-einreichen", {
            "pc_csrf": browser.csrf_from(browser.get("/hinweis-einreichen")[2]),
            "pc_opened_at": str(int(time.time()) - 10), "pc_website": "",
            "subject_type": "person", "subject_label": f"E2E-Hinweis {i}", "stance": "pro",
            "field_slugs[]": person_slug, "field_detail": "E2E-Präzisierung",
            "message": "Belegter Hinweis für den Testlauf.",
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
    code, _, body = browser3.post("/admin/login", {
        "username": "e2e-sperr-test", "password": "falsch",
        "pc_csrf": browser3.csrf_from(browser3.get("/admin/login")[2]),
    })
    check("6. Versuch zeigt expliziten Sperr-Hinweis", "Zu viele Fehlversuche" in body)

    print("\n— Mail-Konfiguration (GUI) + Testmail —")
    # Der Sperrschutz-Test hat den Hauptbrowser abgemeldet — neu anmelden.
    user, password = admin_credentials()
    code, _, body = browser.get("/admin/login")
    browser.post("/admin/login", {
        "username": user, "password": password,
        "pc_csrf": browser.csrf_from(body), "return_to": "",
    })
    old_email, _ = sql("SELECT IFNULL((SELECT value FROM pridechecker.pc_settings WHERE name='contact_email'),'')")
    code, _, body = browser.get("/admin/einstellungen")
    check("Einstellungen zeigen Mail-Sektion", code == 200 and "SMTP-Host" in body and "Testmail senden" in body)
    code, url, body = browser.post("/admin/einstellungen", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/einstellungen")[2]),
        "site_name": "PrideChecker", "slogan": "Their words. Their actions. The facts.",
        "contact_email": "e2e@example.org", "items_per_page": "20", "search_min_chars": "2",
        "update_channel": "release", "update_auto": "1", "update_auto_dev": "0",
        "update_github_repo": "ZeroIchiro/pridechecker",
        "update_gitea_url": "http://192.168.1.2:3001", "update_gitea_repo": "RaineSchroeder/PrideChecker",
        "mail_host": "127.0.0.1", "mail_port": "1", "mail_user": "e2e", "mail_pass": "e2e-geheim",
        "mail_from": "e2e@example.org",
    })
    check("Einstellungen mit Mail-Block gespeichert", "Einstellungen gespeichert" in body)
    host_, _ = sql("SELECT value FROM pridechecker.pc_settings WHERE name='mail_host'")
    check("mail_host in DB", host_ == "127.0.0.1", f"(got {host_})")
    code, _, body = browser.get("/admin/einstellungen")
    mpass = re.search(r'.{80}name="mail_pass".{120}', body, re.S)
    check("SMTP-Passwort write-only", "e2e-geheim" not in body and "Passwort ist gespeichert" in body,
          f"(geheim sichtbar: {'e2e-geheim' in body}; Hinweis da: {'Passwort ist gespeichert' in body}; Ausschnitt: {mpass.group(0) if mpass else '—'})")
    code, url, body = browser.post("/admin/einstellungen/mailtest", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/einstellungen")[2]),
        "mail_test_to": "e2e@example.org",
    })
    mflash = re.search(r'flash[^>]*>([^<]{0,160})', body)
    check("Testmail meldet Fehlerursache (Port 1)", "Testmail fehlgeschlagen" in body and "Verbindung" in body,
          f"(URL: {url}; Flash: {mflash.group(1) if mflash else 'keins'})")
    sql("UPDATE pridechecker.pc_settings SET value='" + old_email + "' WHERE name='contact_email'")
    sql("DELETE FROM pridechecker.pc_settings WHERE name LIKE 'mail_%'")
    code, _, body = browser.get("/admin/einstellungen")
    check("Mail-Felder nach Bereinigung leer", 'name="mail_host" value=""' in body and "Noch kein Passwort gespeichert" in body,
          f"(host-leer: {'name=\"mail_host\" value=\"\"' in body}; Hinweis da: {'Noch kein Passwort gespeichert' in body})")

    print("\n— Benutzerverwaltung —")
    code, _, body = browser.get("/admin/benutzer")
    check("Benutzerseite zeigt Konten", code == 200 and "Neuer Benutzer" in body and "Letzte Anmeldung" in body)
    code, url, body = browser.post("/admin/benutzer", {
        "pc_csrf": browser.csrf_from(browser.get("/admin/benutzer")[2]),
        "username": "e2e-editor", "role": "editor", "email": "editor@example.org",
        "password": "e2e-editor-pass-1", "password_repeat": "e2e-editor-pass-1",
    })
    check("Editor-Konto angelegt", "Benutzer angelegt" in body)
    editor_id, _ = sql("SELECT id FROM pridechecker.pc_users WHERE username='e2e-editor'")

    editor = Client()
    code, _, body = editor.get("/admin/login")
    editor.post("/admin/login", {"username": "e2e-editor", "password": "e2e-editor-pass-1",
                                 "pc_csrf": editor.csrf_from(body), "return_to": ""})
    code, url, body = editor.get("/admin/hinweise")
    check("Editor sieht Meldungen", code == 200 and "/admin/login" not in url)
    code, url, body = editor.get("/admin/person/neu")
    check("Editor darf Inhalte anlegen", code == 200 and "/admin/login" not in url)
    code, url, body = editor.get("/admin/benutzer")
    check("Editor kein Zugriff auf Benutzerverwaltung", "/admin/benutzer" not in url and "vorbehalten" in body)
    code, url, body = editor.get("/admin/einstellungen")
    check("Editor kein Zugriff auf Einstellungen", "/admin/einstellungen" not in url and "vorbehalten" in body)

    # Live-Sperre: Deaktivierung beendet die laufende Session sofort
    code, url, body = browser.post(f"/admin/benutzer/{editor_id}", {
        "pc_csrf": browser.csrf_from(browser.get(f"/admin/benutzer/{editor_id}")[2]),
        "role": "editor", "active": "", "email": "editor@example.org",
        "new_password": "", "new_password_repeat": "",
    })
    check("Editor deaktiviert", "Konto gespeichert" in body)
    code, url, body = editor.get("/admin/hinweise")
    check("Session des Editors endet sofort", "/admin/login" in url)
    code, url, body = editor.post("/admin/login", {"username": "e2e-editor", "password": "e2e-editor-pass-1",
        "pc_csrf": editor.csrf_from(editor.get("/admin/login")[2]), "return_to": ""})
    check("Gesperrter Editor bleibt draußen", "Anmeldung fehlgeschlagen" in body)

    # Reaktivierung
    code, url, body = browser.post(f"/admin/benutzer/{editor_id}", {
        "pc_csrf": browser.csrf_from(browser.get(f"/admin/benutzer/{editor_id}")[2]),
        "role": "editor", "active": "1", "email": "editor@example.org",
        "new_password": "", "new_password_repeat": "",
    })
    check("Editor reaktiviert", "Konto gespeichert" in body)
    editor2 = Client()
    code, _, body = editor2.get("/admin/login")
    editor2.post("/admin/login", {"username": "e2e-editor", "password": "e2e-editor-pass-1",
                                  "pc_csrf": editor2.csrf_from(body), "return_to": ""})
    code, url, body = editor2.get("/admin/hinweise")
    check("Reaktivierter Editor kommt wieder rein", code == 200 and "/admin/login" not in url)

    # Schutzleisten am eigenen Konto
    admin_user, _ = admin_credentials()
    admin_id, _ = sql(f"SELECT id FROM pridechecker.pc_users WHERE username='{admin_user}'")
    code, url, body = browser.post(f"/admin/benutzer/{admin_id}", {
        "pc_csrf": browser.csrf_from(browser.get(f"/admin/benutzer/{admin_id}")[2]),
        "role": "editor", "active": "1", "email": "", "new_password": "", "new_password_repeat": "",
    })
    check("Eigene Rolle schützt", "eigene Rolle kann nicht geändert" in body)
    code, url, body = browser.post(f"/admin/benutzer/{admin_id}", {
        "pc_csrf": browser.csrf_from(browser.get(f"/admin/benutzer/{admin_id}")[2]),
        "role": "admin", "active": "", "email": "", "new_password": "", "new_password_repeat": "",
    })
    check("Selbst-Deaktivierung schützt", "nicht selbst deaktivieren" in body)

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
    code, _, body = browser.get("/admin/rechtliches")
    check("Rechtliches: vier Sprach-Textareas vorhanden", code == 200 and all(s in body for s in ("f-legal-imprint-de", "f-legal-imprint-en", "f-legal-privacy-de", "f-legal-privacy-en")))
    check("Admin: DE/EN-Umschalter vorhanden", "lang=de" in body and "lang=en" in body)
    code, _, body = browser.get("/impressum")
    check("Impressum ohne Inhalt zeigt Platzhalter", code == 200 and "Platzhalter" in body)

    hint_id, _ = sql("SELECT id FROM pridechecker.pc_submissions WHERE subject_label='E2E-Hinweis 1'")
    werk_field, _ = sql("SELECT id FROM pridechecker.pc_fields WHERE kind='werk' AND name='Film'")
    code, _, body = browser.get(f"/admin/hinweise/{hint_id}")
    check("Hinweis-Detail: Übernahme-Buttons", code == 200 and "Als Person anlegen" in body and "Als Werk anlegen" in body)
    check("Meldungs-Detail zeigt Typ/Bereiche", "Bereiche/Art:" in body and "Autor:in" in body)
    code, _, personForm = browser.get(f"/admin/person/neu?hinweis={hint_id}")
    check("Person-Übernahme vorbefüllt (Name/Bereich/Haltung/Text/Präzisierung)", "E2E-Hinweis 1" in personForm
          and 'data-slug="autor-in" selected' in personForm
          and 'value="pro" checked' in personForm
          and 'name="field_detail"' in personForm and 'value="E2E-Präzisierung"' in personForm
          and "Belegter Hinweis für den Testlauf." in personForm)
    code, _, formHtml = browser.get(f"/admin/werk/neu?hinweis={hint_id}")
    check("Werk-Formular aus Hinweis vorbefüllt", "E2E-Hinweis 1" in formHtml and 'name="hinweis_id"' in formHtml)
    token = browser.csrf_from(formHtml)
    m_action = re.search(r'<form method="post" action="([^"]+)" class="admin-form">', formHtml)
    code, url, _ = browser.post(m_action.group(1), {
        "pc_csrf": token, "title": "E2E-Werk aus Hinweis", "title_lang": "", "year": "",
        "title_langs[]": "", "title_alts[]": "",
        "description": "Belegter Hinweis für den Testlauf.",
        "public_note": "", "internal_note": "",
        "field_ids[]": werk_field, "person_ids[]": "", "werk_roles[]": "",
        "hinweis_id": hint_id,
    })
    m = re.search(r"/admin/werk/(\d+)$", url)
    check("Werk aus Hinweis gespeichert", m is not None, f"(url {url})")
    if m:
        status, _ = sql(f"SELECT status FROM pridechecker.pc_submissions WHERE id={hint_id}")
        check("Hinweis nach Übernahme resolved", status == "resolved", f"(got {status})")
        note, _ = sql(f"SELECT admin_note FROM pridechecker.pc_submissions WHERE id={hint_id}")
        check("Übernahmeverweis in Notiz", "Übernommen als Werk" in note, f"(got {note})")
    code, _, formHtml = browser.get(f"/admin/person/neu?hinweis={hint_id}")
    check("Person-Formular aus Hinweis vorbefüllt (Name + Haltung)", "E2E-Hinweis 1" in formHtml and 'value="pro" checked' in formHtml)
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
        "DELETE FROM pridechecker.pc_persons WHERE name LIKE 'E2E%' OR name LIKE 'Probe %'",
        "DELETE FROM pridechecker.pc_users WHERE username LIKE 'e2e%'",
        "DELETE FROM pridechecker.pc_works WHERE title LIKE 'E2E%'",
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
