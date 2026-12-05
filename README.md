# AHX DMS

**Version:** 0.1.0
**Autor:** Alexander Herbst
**Lizenz:** GPL-2.0-or-later
**Voraussetzungen:** WordPress ≥ 7.0, PHP ≥ 8.3 (mit `zip`, `mbstring`, `fileinfo`; `sodium` für E-Mail-Abruf), MySQL ≥ 8.0 / MariaDB ≥ 10.6

## Beschreibung

AHX DMS ist ein Dokumentenmanagementsystem für WordPress: Erfassung, Indizierung, Speicherung und Archivierung von Unterlagen und Dokumenten – vollständig lokal, ohne externe Dienste, Cloud-APIs oder CDNs.

## Funktionen

- **Erfassung**
  - Drag-&-Drop-Mehrfach-Upload im Backend (mit klassischem Fallback ohne JavaScript)
  - Überwachtes Import-Verzeichnis (`uploads/ahx-dms/inbox`), z. B. für Netzwerkscanner
  - Import aus der WordPress-Mediathek
  - E-Mail-Postfach-Abruf per IMAP (Anhänge und/oder komplette E-Mail als .eml)
- **Indizierung**
  - Metadaten: Dokumentdatum, Korrespondent, Aktenzeichen, Betrag/Währung, Fälligkeit/Wiedervorlage, Notizen
  - Kategorien (hierarchisch), Schlagwörter, Korrespondenten
  - Frei definierbare Zusatzfelder (Text, Zahl, Datum, Auswahl)
  - Automatische Volltextextraktion (PDF, DOCX, XLSX, ODT, ODS, TXT, CSV, MD, EML) mit Volltextsuche
- **Speicherung**
  - Geschütztes Verzeichnis, Auslieferung nur über rechtegeprüften Download
  - Dateiversionierung mit Historie und SHA-256-Hashes, Duplikat-Hinweis
- **Archivierung**
  - Lückenloser Audit-Trail
  - Papierkorb und Aufbewahrungsfristen mit Löschschutz und Review-Liste
- **Sicherheit & Datenschutz**
  - Eigene Rollen (DMS-Manager, DMS-Benutzer) und Capabilities
  - Nonces, Capability-Prüfungen, Prepared Statements, Rate-Limiting
  - Verschlüsselte Speicherung der Postfach-Zugangsdaten (libsodium)
  - WordPress-Privacy-Exporter/-Eraser; keine Datenübertragung an Dritte

## Erste Schritte

1. Plugin aktivieren – Rollen, Tabellen und das geschützte Verzeichnis werden automatisch angelegt.
2. Unter **AHX DMS → Einstellungen** Dateitypen, Größenlimit und optional Aufbewahrungsfrist, Import-Verzeichnis und E-Mail-Abruf konfigurieren.
3. Unter **AHX DMS → Erfassen** Dokumente hochladen.
4. Kategorien/Schlagwörter/Korrespondenten über die gleichnamigen Menüpunkte pflegen.

## REST-API

Namespace `ahx-dms/v1` (nur für angemeldete Benutzer mit entsprechenden Rechten, Cookie-Auth + `X-WP-Nonce`):

| Route | Methoden | Zweck |
|---|---|---|
| `/documents` | GET, POST | Liste/Suche, Upload |
| `/documents/{id}` | GET, PATCH, DELETE | Details, Metadaten, Papierkorb/Löschen |
| `/documents/{id}/restore` | POST | Wiederherstellen |
| `/documents/{id}/versions` | GET, POST | Versionen, neue Version |
| `/documents/{id}/audit` | GET | Audit-Einträge |
| `/search?q=` | GET | Volltext-/Metadatensuche |
| `/fields` | GET, POST | Zusatzfelder |

## Erweiterbarkeit (Hooks)

- `ahx_dms_allowed_file_types` – zusätzliche Dateitypen erlauben
- `ahx_dms_text_extractors` – eigene Textextraktoren registrieren (z. B. OCR)
- `ahx_dms_retention_is_protected` – Aufbewahrungslogik anpassen
- `ahx_dms_mail_ssl_verify` – TLS-Zertifikatsprüfung des Mail-Abrufs steuern

## Bekannte Limitationen

- **MSG-Dateien** (Outlook) werden gespeichert, aber nicht volltextindiziert.
- **PDF ohne Textebene** (reine Scans) liefern keinen Volltext; eine OCR-Anbindung ist über den Extraktor-Filter vorgesehen.
- **PDF-/QR-Deckblätter** sind noch nicht enthalten (Adapter-Schnittstellen vorhanden, Umsetzung geplant).
- **Nginx-Betreiber** müssen das Verzeichnis `uploads/ahx-dms/` serverseitig sperren (siehe SECURITY.md).
- Der IMAP-Client unterstützt LOGIN-Authentifizierung (kein OAuth2/XOAUTH2).
- Volltextsuche hängt von den FULLTEXT-Fähigkeiten der Datenbank ab (Mindestwortlänge etc.); für kurze Begriffe greift ein LIKE-Fallback.

## Dokumentation

Details siehe DECISIONS.md, REQUIREMENTS.md, ROADMAP.md, TRACEABILITY.md, SECURITY.md, PRIVACY.md, THIRD-PARTY-NOTICES.md, CHANGELOG.md.
