# Roadmap – AHX DMS (ahx_wp_dms)

## Phase 0 – Grundgerüst ✅ (v0.1.0)
- Bootstrap, Autoloader, Service-Container
- Aktivierung: Tabellen (dbDelta), Rollen/Capabilities, Schutzverzeichnis, Cron-Events
- Git-Steuerdateien (.gitignore/.gitattributes), Projektdokumentation
- i18n-Grundlage (POT + de_DE)

## Phase 1 – MVP ✅ (v0.1.0)
- Browser-Upload (Drag & Drop, Mehrfach, REST) + klassisches Fallback-Formular
- Dokumentenliste (WP_List_Table) mit Filtern, Suche, Papierkorb-Ansicht, Bulk-Aktionen
- Dokument-Detailseite (Metadaten, Kategorien/Schlagwörter/Korrespondenten)
- Sicherer Download-Controller (Nonce + Capability + nosniff)
- Audit-Trail inkl. Admin-Seite
- Einstellungen (Dateitypen, Größenlimit, Datenschutz, Uninstall-Opt-in)

## Phase 2 – Indizierung & Versionierung ✅ (v0.1.0)
- Textextraktoren: PDF (gebündelter Parser), Office (nativ), Text, EML
- Asynchrone Index-Queue (Cron) + kombinierte Volltext-/Metadatensuche
- Dateiversionierung mit Historie und Einzel-Download
- Überwachtes Import-Verzeichnis (Cron + manuell)
- Mediathek-Import

## Phase 3 – E-Mail & Aufbewahrung ✅ (v0.1.0)
- IMAP-Abruf (eigener TLS-Socket-Client), verschlüsselte Zugangsdaten (libsodium)
- Modi (Anhänge/EML/beides), Verbleib (gelesen/löschen), Test-/Sofort-Abruf
- Aufbewahrungsfristen mit Löschschutz, täglicher Review-Cron, Review-Hinweis
- Zusatzfelder-Verwaltung (Text/Zahl/Datum/Auswahl)

## Phase 4 – REST & Privacy ✅ (v0.1.0, PDF/QR offen)
- REST-API `ahx-dms/v1` (Dokumente, Versionen, Audit, Suche, Felder)
- Rate-Limiting auf Schreib-Endpunkten
- WP-Privacy-Exporter/-Eraser
- **Offen:** PDF-/QR-Deckblätter (Adapter-Schnittstellen vorhanden; Implementierung geplant)

## Phase 5 – Qualitätssicherung ✅ (v0.1.0)
- PHP-Lint, PHPCS (WordPress Coding Standards), PHPUnit-Unit-Tests (lokal)
- Security-/A11y-/Performance-/Privacy-Review
- Dokumentation der Limitationen (README.md)

## Geplante Erweiterungen (Backlog)
1. **PDF-/QR-Deckblätter** (FPDF + phpqrcode lokal, hinter vorhandenen Adaptern)
2. **OCR-Anbindung** (lokales Tesseract über `ahx_dms_text_extractors`-Filter, optional via ahx_wp_ocr)
3. Frontend-Ansicht für eingeloggte Benutzer (Shortcode/Block)
4. MSG-Textextraktion (Outlook-Binärformat)
5. Export (ZIP-Sammelexport, CSV-Metadatenliste)
6. Feinere Rechte pro Kategorie/Dokument
7. E-Mail-Regelwerk (Absender → Kategorie-Mapping)
