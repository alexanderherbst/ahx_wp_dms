# Anforderungen – AHX DMS (ahx_wp_dms)

Abgestimmter Funktionsumfang (Befragung vom 05.12.2025). Status: A = abgenommen.

## R-01 Grundlagen
- **R-01.1 (A)** WordPress-Plugin `ahx_wp_dms`, Anzeigename „AHX DMS“, Textdomain `ahx-wp-dms`, GPL-2.0-or-later, Version 0.1.0, Autor Alexander Herbst, keine Author-URI.
- **R-01.2 (A)** Zielumgebung: WP ≥ 7.0, PHP ≥ 8.3, MySQL ≥ 8.0 / MariaDB ≥ 10.6, aktuelle Browser.
- **R-01.3 (A)** Keine externen Dienste/APIs/CDNs; alle Assets lokal; kein Build-Tooling auf dem Produktivserver.
- **R-01.4 (A)** Alle UI-Strings übersetzbar; deutsche Übersetzung wird mitgeliefert; POT-Template vorhanden.
- **R-01.5 (A)** `ahx_wp_core` darf als Basis genutzt werden (Logging); Plugin bleibt ohne Core funktionsfähig.

## R-02 Speicherung & Datenmodell
- **R-02.1 (A)** Dateien in geschütztem Verzeichnis unterhalb `uploads/ahx-dms` mit Zugriffsschutz; Auslieferung nur über rechtegeprüften Download-Controller.
- **R-02.2 (A)** Hybrid-Datenmodell: CPT `ahx_dms_doc` + Postmeta; eigene Tabellen für Versionen, Audit, Volltext, Felddefinitionen.
- **R-02.3 (A)** SHA-256-Hash je Dateiversion, Duplikat-Hinweis beim Erfassen.

## R-03 Nutzung & Rechte
- **R-03.1 (A)** Bedienung ausschließlich im WP-Admin-Backend (MVP); Frontend optional später.
- **R-03.2 (A)** Rollen `ahx_dms_manager` (alles) und `ahx_dms_user` (lesen/erfassen/bearbeiten); Administratoren haben alle Rechte; eigene Capabilities.

## R-04 Dateitypen
- **R-04.1 (A)** Erlaubt: PDF; Bilder (JPG/PNG/TIFF/WebP); Office (DOCX/XLSX/ODT/ODS); Text (TXT/CSV/MD); E-Mail (EML/MSG). ZIP optional zuschaltbar.
- **R-04.2 (A)** Erweiterbarkeit: Typgruppen per Einstellung, weitere Formate per Filter `ahx_dms_allowed_file_types`.
- **R-04.3 (A)** Validierung: Extension-Whitelist + finfo-MIME-Abgleich + Größenlimit.

## R-05 Indizierung & Suche
- **R-05.1 (A)** Metadaten: Titel, Dokumentdatum, Korrespondent (Taxonomie), Aktenzeichen/Referenz, Betrag + Währung, Fälligkeits-/Wiedervorlagedatum, Notizen, Kategorien (hierarchisch), Schlagwörter.
- **R-05.2 (A)** Frei definierbare Zusatzfelder (Text/Zahl/Datum/Auswahl) mit Verwaltungs-UI.
- **R-05.3 (A)** Volltextextraktion aus PDF/Office/Text/EML + kombinierte Volltext-/Metadatensuche. OCR-Schnittstelle vorgesehen (Filter `ahx_dms_text_extractors`), Tesseract-Anbindung später.
- **R-05.4 (A)** Indizierung asynchron (Cron-Queue), Statusanzeige je Version.

## R-06 Versionierung
- **R-06.1 (A)** Dokumente können neue Dateiversionen erhalten; alle Versionen bleiben erhalten und sind einzeln herunterladbar.

## R-07 Archivierung & Audit
- **R-07.1 (A)** Lückenloser Audit-Trail aller Aktionen (Benutzer, Zeit UTC, Aktion, Details) mit eigener Admin-Seite und Filterung.
- **R-07.2 (A)** Papierkorb (Soft-Delete) mit Wiederherstellung.
- **R-07.3 (A)** Aufbewahrungsfristen: Dokument ist bis Fristablauf gegen endgültiges Löschen geschützt; danach Lösch-Review-Liste. Standardfrist konfigurierbar.

## R-08 Erfassungswege
- **R-08.1 (A)** Browser-Upload mit Drag & Drop und Mehrfach-Upload (REST) + klassisches Fallback-Formular ohne JavaScript.
- **R-08.2 (A)** Überwachtes Import-Verzeichnis (`uploads/ahx-dms/inbox`) mit Cron-Import (z. B. Scanner-Ablage), manuell auslösbar.
- **R-08.3 (A)** Import aus der WordPress-Mediathek (Kopie).
- **R-08.4 (A)** E-Mail-Postfach-Abruf per IMAP (priorisiert): SSL/STARTTLS, verschlüsselte Zugangsdaten, Modi (Anhänge/EML/beides), Verbleib (gelesen/löschen), Test- und Sofort-Abruf.

## R-09 PDF/QR
- **R-09.1 (A)** Serverseitige PDF-/QR-Erzeugung (Deckblätter) erst in späterer Phase; Adapter-Schnittstellen ab Start vorhanden.

## R-10 Sicherheit (Querschnitt)
- **R-10.1 (A)** Nonces, Capability-Checks, Prepared Statements, Output-Escaping, Input-Sanitization, CSRF-/XSS-/SQLi-/IDOR-Schutz, Rate-Limiting auf Schreib-Endpunkten, kein eval/unserialize, kontrollierte Dateierstellung, sichere Downloads, keine Stacktraces für Besucher.

## R-11 Datenschutz
- **R-11.1 (A)** Keine Datenübertragung an Dritte; IP-Speicherung im Audit nur Opt-in; WP-Privacy-Exporter/-Eraser für Audit-Benutzerbezüge; Uninstall löscht Daten nur nach Opt-in.

## R-12 Entwicklung & Repo
- **R-12.1 (A)** Entwicklungsdateien (Tests, Tools, Linter-Konfiguration) verbleiben lokal; `.gitignore`/`.gitattributes` steuern den GitHub-Umfang.
- **R-12.2 (A)** Dokumentation: DECISIONS.md, ROADMAP.md, REQUIREMENTS.md, TRACEABILITY.md, SECURITY.md, PRIVACY.md, CHANGELOG.md, THIRD-PARTY-NOTICES.md, README.md.
