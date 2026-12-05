# Architekturentscheidungen – AHX DMS (ahx_wp_dms)

Dieses Dokument hält alle wesentlichen Architektur- und Detailentscheidungen fest.

## D-001: Namenskonventionen
- **Klassen:** Namespace `AHX\DMS\…`, PSR-4-artig unter `includes/` (eigener Autoloader, kein Composer zur Laufzeit).
- **Funktionen/Optionen/Hooks/Nonces/Transients/Cron-Hooks:** Präfix `ahx_dms_`.
- **Datenbanktabellen:** `{$wpdb->prefix}ahx_dms_versions`, `…_audit`, `…_content`, `…_fields`.
- **Custom Post Type:** `ahx_dms_doc`; Taxonomien `ahx_dms_category`, `ahx_dms_tag`, `ahx_dms_correspondent`.
- **REST-Namespace:** `ahx-dms/v1`.
- **Script-/Style-Handles:** `ahx-dms-admin`.
- **Capabilities:** `ahx_dms_read`, `ahx_dms_upload`, `ahx_dms_edit`, `ahx_dms_delete`, `ahx_dms_manage_settings`, `ahx_dms_manage_fields`, `ahx_dms_view_audit`.
- **Rollen:** `ahx_dms_manager` (alle Rechte), `ahx_dms_user` (lesen/erfassen/bearbeiten). Administratoren erhalten alle Capabilities.

## D-002: Datenmodell (Hybrid)
CPT + Postmeta für Dokument-Metadaten (gute WP-Integration, Papierkorb, Autor), eigene Tabellen für Dateiversionen, Audit-Trail, Volltext-Inhalt (FULLTEXT-Index) und Zusatzfeld-Definitionen (sauberes Schema, Performance). Zusatzfeld-**Werte** liegen als Postmeta (`_ahx_dms_cf_{key}`), damit sie WP-Query-fähig bleiben.

## D-003: Dateispeicherung
Dateien liegen unter `wp-content/uploads/ahx-dms/JJJJ/MM/` mit zufälligen UUID-Dateinamen. Schutz durch `.htaccess` (Apache 2.2/2.4), `web.config` (IIS) und `index.php`. Auslieferung ausschließlich über `admin-post.php?action=ahx_dms_download` mit Login-, Nonce- und Capability-Prüfung, `X-Content-Type-Options: nosniff` und kontrolliertem `Content-Disposition`. Inline-Anzeige nur für unkritische Typen (PDF, JPEG, PNG, WebP, TXT); alles andere erzwingt Download. Hinweis: Auf Nginx muss der Betreiber den Pfad selbst sperren (dokumentiert in SECURITY.md).

## D-004: ahx_wp_core-Integration
`ahx_wp_core` darf vorausgesetzt werden, das DMS nutzt dessen Logging (`ahx_wp_core_log`), bleibt aber ohne Core lauffähig (Fallback auf `error_log` nur bei `WP_DEBUG`). Dadurch bleibt das Plugin eigenständig publizierbar.

## D-005: Textextraktion
- TXT/CSV/MD: nativ (inkl. UTF-8-Normalisierung).
- DOCX/XLSX/ODT/ODS: nativ über `ZipArchive` + XML-Striping (kein Fremdcode).
- EML: eigener minimaler MIME-Parser (`AHX\DMS\Mail\MimeMessageParser`).
- PDF: gebündelte Bibliothek **smalot/pdfparser v2.12.0** (LGPL-3.0, GPL-kompatibel) hinter dem Adapter `PdfExtractor`; wird nur beim Indizieren eines PDFs geladen.
- MSG (Outlook): wird gespeichert, aber **nicht** indiziert (dokumentierte Limitation).
- Erweiterbar über Filter `ahx_dms_text_extractors`.

## D-006: Asynchrone Indizierung
Extraktion läuft über WP-Cron (`ahx_dms_cron_index`, alle 5 Minuten, max. 5 Dateien / 20 s pro Lauf), damit Uploads schnell bleiben. Status pro Version: `pending`, `done`, `failed`, `unsupported`.

## D-007: Suche
Kombinierte Suche: Titel (LIKE), Aktenzeichen/Notizen (Postmeta LIKE), Korrespondenten-Name (LIKE) und Volltext (`MATCH … AGAINST`, Fallback LIKE für Kurzbegriffe/Stoppwörter). MySQL 8 / MariaDB 10.6 unterstützen FULLTEXT auf InnoDB.

## D-008: Aufbewahrung (Retention)
`retention_until` (Y-m-d) pro Dokument; optional automatische Standardfrist (Jahre) für neue Dokumente. Papierkorb ist immer erlaubt; **endgültiges** Löschen wird vor Fristablauf serverseitig blockiert (`pre_delete_post`-Filter). Override nur über dokumentierten Filter `ahx_dms_retention_is_protected` oder Opt-in-Uninstall. Täglicher Cron erstellt eine Review-Liste abgelaufener Dokumente. Die Aufbewahrungsfrist darf nur von Benutzern mit `ahx_dms_manage_settings` geändert werden.

## D-009: Audit-Trail
Jede relevante Aktion (Erfassen, Ändern, Version, Download, Papierkorb, Wiederherstellen, Löschen, Indizieren, Import, Mail-Abruf, Einstellungen) wird mit Benutzer-ID und UTC-Zeitstempel protokolliert. IP-Speicherung ist Opt-in (Datenschutz). Audit-Einträge überleben die Dokumentlöschung (Nachvollziehbarkeit); der Privacy-Eraser anonymisiert Benutzerbezüge.

## D-010: E-Mail-Abruf
Eigener minimaler IMAP-Client über TLS-Sockets (`stream_socket_client`), keine Abhängigkeit von der PHP-imap-Extension. Unterstützt SSL, STARTTLS, LOGIN, UID SEARCH UNSEEN, UID FETCH, UID STORE. Das Postfach-Passwort wird mit libsodium (`crypto_secretbox`, Schlüssel aus `wp_salt('auth')`) verschlüsselt gespeichert; ohne sodium ist die Funktion deaktiviert. Zertifikatsprüfung ist aktiv (abschaltbar nur per Filter `ahx_dms_mail_ssl_verify`). Modi: nur Anhänge / nur EML / beides; danach „gelesen markieren“ oder löschen. Max. 10 Nachrichten pro Lauf (alle 15 Minuten).

## D-011: Duplikaterkennung
SHA-256-Hash jeder Dateiversion; beim Erfassen wird auf vorhandene Hashes geprüft und ein Hinweis („mögliches Duplikat von #…“) zurückgegeben. Es wird bewusst **nicht** automatisch verweigert (gleiche Datei kann bewusst mehrfach abgelegt werden).

## D-012: Rate-Limiting
Transient-basierter Fixed-Window-Limiter pro Benutzer (bzw. gehashter IP): Upload 120/5 min, Feldverwaltung 30/5 min. REST-Schreibrouten prüfen den Limiter zusätzlich zu Nonce + Capability.

## D-013: Git-/Release-Steuerung
`.gitignore` hält Entwicklungsdateien lokal (`tests/`, `tools/`, `vendor/`, `node_modules/`, `phpcs.xml.dist`, `phpunit.xml.dist`, `composer.*`, `package*.json`). `.gitattributes` markiert zusätzlich Doku-/Dev-Pfade mit `export-ignore` für Release-Archive. Commit/Push erfolgt über das vorhandene Tool `ahx_wp_github` (Git-Repo im Plugin-Verzeichnis).

## D-014: PDF-/QR-Erzeugung (Deckblätter)
Adapter-Schnittstellen `PdfGeneratorInterface` / `QrGeneratorInterface` existieren ab Phase 0. Die konkrete Implementierung (lokale GPL-kompatible Bibliotheken) folgt in einer späteren Phase (laut Anforderung „later_phase“); bis dahin gibt es keine PDF-Erzeugung im Plugin.

## D-015: Internationalisierung
Quellstrings in Englisch, vollständige deutsche Übersetzung (`languages/ahx-wp-dms-de_DE.po/.mo`) wird mitgeliefert; Standard-UI-Sprache ist damit bei deutschen Installationen Deutsch. POT-Template (`ahx-wp-dms.pot`) liegt bei; weitere Sprachen sind ohne Codeänderung ergänzbar. Erzeugung über lokales Dev-Tool `tools/i18n.php` (bleibt lokal).

## D-016: Mediathek-Import kopiert
Beim Import aus der Mediathek wird die Datei **kopiert** (nicht verschoben), damit bestehende Einbettungen auf der Website nicht brechen.

## D-017: Uninstall-Verhalten
Deinstallation löscht Daten **nur**, wenn die Option „Daten bei Deinstallation löschen“ explizit aktiviert wurde. Standard: alle Daten bleiben erhalten.

## D-018: Dokumentationssprache
Projektdokumentation in Deutsch (Zielgruppe des Betreibers); Quellcode-Kommentare und übersetzbare Quellstrings in Englisch (WordPress-Konvention).

## D-019: Upload-Verarbeitung
Browser-Uploads laufen bevorzugt über die REST-API (`POST /ahx-dms/v1/documents`, Drag & Drop, Mehrfach-Upload, Vanilla JS). Ein klassisches `admin-post.php`-Formular existiert als progressives Fallback ohne JavaScript. Beide Wege nutzen denselben `UploadService` (Validierung: Größe, Extension-Whitelist, finfo-MIME-Abgleich).

## D-020: Erweiterbarkeit Dateitypen
Typgruppen (PDF/Bilder/Office/Text/E-Mail/ZIP) sind per Einstellung schaltbar; zusätzliche Formate können Dritte über den Filter `ahx_dms_allowed_file_types` ergänzen (Anforderung „Erweiterungsoption“).
