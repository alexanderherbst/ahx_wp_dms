# Traceability-Matrix – AHX DMS

Zuordnung Anforderung → Implementierung → Test (Tests liegen lokal unter `tests/`, nicht im Repo).

| Anforderung | Implementierung | Test / Verifikation |
|---|---|---|
| R-01.1 Plugin-Identität | `ahx_wp_dms.php` (Header) | Manuell: Plugin-Liste |
| R-01.3 Keine externen Dienste | gesamter Code (keine HTTP-Aufrufe außer benutzerkonfiguriertem IMAP), Assets lokal | Code-Review; `grep` auf externe URLs |
| R-01.4 i18n | alle Strings mit `__()`/`esc_html__()` u. a.; `languages/ahx-wp-dms.pot`, `…-de_DE.po/.mo`; `Plugin::on_init()` | `tools/i18n.php`, `tools/check-mo.php` |
| R-01.5 Core-Integration | `Plugin::log()` | `tests/Unit/` (Fallback-Logik), Code-Review |
| R-02.1 Geschützte Speicherung | `Storage/FileStorage.php` (`prepare`, `store`, `absolute_path`), `Storage/DownloadController.php` | `tests/Unit/FileStorageTest.php`; manuell: Direktzugriff 403 |
| R-02.2 Hybrid-Datenmodell | `Database/Schema.php`, `Domain/PostTypes.php`, `Domain/DocumentRepository.php`, `Domain/VersionRepository.php` | Aktivierung + Smoke-Test |
| R-02.3 SHA-256 + Duplikate | `FileStorage::sha256()`, `VersionRepository::find_by_hash()`, `UploadService::validate_and_store()` | `tests/Unit/` + manuell |
| R-03.1 Backend-only | `Admin/Admin.php` (nur `is_admin()`), CPT `public => false` | Code-Review |
| R-03.2 Rollen/Capabilities | `Security/Capabilities.php`, Permission-Checks überall | `tests/Unit/CapabilitiesTest.php` (Liste), manuell |
| R-04.1–3 Dateityp-Validierung | `Security/MimeValidator.php`, `Options.php` | `tests/Unit/MimeValidatorTest.php` |
| R-05.1 Metadaten | `Domain/DocumentRepository.php` (Meta-Map, Sanitizing), `templates/document-edit-page.php` | `tests/Unit/DocumentMetaTest.php` |
| R-05.2 Zusatzfelder | `Domain/FieldRepository.php`, `templates/fields-page.php`, `Admin::handle_field_save()` | `tests/Unit/FieldRepositoryTest.php` |
| R-05.3 Volltext | `Indexing/*` (Extraktoren, `SearchService`, `ContentRepository`) | `tests/Unit/ExtractorsTest.php` |
| R-05.4 Async-Queue | `Indexing/IndexService.php`, `Setup/Cron.php` | Code-Review + manuell |
| R-06.1 Versionierung | `Domain/VersionRepository.php`, `Capture/UploadService::ingest_new_version()`, REST `/versions` | manuell + REST-Test |
| R-07.1 Audit-Trail | `Audit/AuditLogger.php`, `Audit/AuditRepository.php`, `templates/audit-page.php` | manuell |
| R-07.2 Papierkorb | `DocumentRepository::trash/restore`, ListTable-Views | manuell |
| R-07.3 Aufbewahrung | `Retention/RetentionService.php` | `tests/Unit/RetentionTest.php` |
| R-08.1 Browser-Upload | `Rest/Api::create_document()`, `assets/js/admin.js`, Fallback `Admin::handle_upload()` | manuell (mit/ohne JS) |
| R-08.2 Import-Verzeichnis | `Capture/InboxImporter.php`, `Setup/Cron.php` | manuell |
| R-08.3 Mediathek-Import | `Capture/MediaLibraryImporter.php`, `Admin::handle_media_import()` | manuell |
| R-08.4 E-Mail-Abruf | `Mail/ImapClient.php`, `Mail/MailFetcher.php`, `Mail/MimeMessageParser.php`, `Security/SecretBox.php` | `tests/Unit/MimeParserTest.php`, `tests/Unit/SecretBoxTest.php`; manuell gegen echtes Postfach |
| R-09.1 PDF/QR-Adapter | `Export/PdfGeneratorInterface.php`, `Export/QrGeneratorInterface.php` | Code-Review (Implementierung Backlog) |
| R-10.1 Sicherheit | Nonces/Caps in `Admin/Admin.php`, `DownloadController`, `Rest/Api`; `RateLimiter`; Prepared Statements in allen Repositories | `tests/Unit/RateLimiterTest.php`, PHPCS-Security-Sniffs, Review |
| R-11.1 Datenschutz | `Privacy.php`, `Options` (IP-Opt-in, Uninstall-Opt-in), `uninstall.php` | Code-Review |
| R-12.1 Repo-Steuerung | `.gitignore`, `.gitattributes` | `git status`-Kontrolle |
