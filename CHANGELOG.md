# Changelog – AHX DMS

Alle nennenswerten Änderungen dieses Projekts werden hier dokumentiert.

## [0.1.0] – 2025-12-05
### Hinzugefügt
- Erstveröffentlichung (MVP + Ausbaustufen 2–4)
- Dokumenterfassung: Drag-&-Drop-Mehrfach-Upload (REST), klassisches Fallback-Formular, überwachtes Import-Verzeichnis, Mediathek-Import, IMAP-Postfach-Abruf
- Indizierung: Metadaten (Datum, Korrespondent, Aktenzeichen, Betrag/Währung, Fälligkeit, Notizen), Kategorien/Schlagwörter/Korrespondenten, frei definierbare Zusatzfelder
- Volltextsuche über extrahierte Inhalte (PDF, DOCX/XLSX/ODT/ODS, TXT/CSV/MD, EML) mit asynchroner Index-Queue
- Dateiversionierung mit SHA-256-Hashes und Duplikat-Hinweis
- Geschützte Dateiablage mit rechtegeprüftem Download-Controller
- Audit-Trail mit Admin-Ansicht und Filterung
- Papierkorb, Aufbewahrungsfristen mit Löschschutz und Review-Liste
- Rollen/Capabilities (`ahx_dms_manager`, `ahx_dms_user`)
- REST-API `ahx-dms/v1` mit Capability-Checks und Rate-Limiting
- WordPress-Privacy-Exporter/-Eraser für Audit-Benutzerbezüge
- Deutsche Übersetzung und POT-Template
