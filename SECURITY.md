# Sicherheitskonzept – AHX DMS

## Bedrohungsmodell & Maßnahmen

| Risiko | Maßnahme |
|---|---|
| Direkter Dateizugriff | Geschütztes Verzeichnis (`.htaccess`, `web.config`, `index.php`), zufällige UUID-Dateinamen, Auslieferung nur über Download-Controller |
| CSRF | Nonces auf allen Formularen (`check_admin_referer`) und Links (`wp_nonce_url`); REST über `X-WP-Nonce` |
| Fehlende Autorisierung | Eigene Capabilities; jede Seite, jeder Handler, jede REST-Route mit Capability-Prüfung |
| IDOR | Download/REST prüfen, dass die Version zu einem existierenden DMS-Dokument gehört; IDs werden nie ohne Berechtigungsprüfung aufgelöst |
| SQL-Injection | Ausschließlich `$wpdb->prepare()` bzw. `insert/update/delete` mit Format-Angaben; Tabellennamen aus Konstanten |
| Stored/Reflected XSS | Kontextgerechtes Escaping in allen Templates (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`, `esc_js`); Eingaben werden sanitisiert gespeichert |
| Schadhafte Uploads | Extension-Whitelist + finfo-MIME-Abgleich + Größenlimit; Speicherung außerhalb ausführbarer Pfade mit neutralen Namen; `nosniff` + kontrolliertes `Content-Disposition` beim Download; Inline-Anzeige nur für sichere Typen |
| Missbrauch der Schreib-Endpunkte | Transient-basiertes Rate-Limiting (Upload 120/5 min pro Benutzer) |
| Geheimnis-Diebstahl (IMAP-Passwort) | libsodium `crypto_secretbox`, Schlüssel aus `wp_salt('auth')`; Passwortfeld write-only; ohne sodium ist Mail-Abruf deaktiviert |
| TLS-Downgrade beim Mail-Abruf | Zertifikatsprüfung standardmäßig aktiv; Deaktivierung nur über expliziten Filter |
| Informationslecks | Keine Stacktraces/technischen Details an Besucher; Fehler als generische `WP_Error`-Meldungen; Logging über ahx_wp_core bzw. nur bei `WP_DEBUG` |
| Unsichere Deserialisierung / eval | Wird nicht verwendet; JSON statt serialize |
| Path Traversal | Autoloader und `FileStorage::absolute_path()` validieren Pfade per Regex (`JJJJ/MM/uuid.ext`), keine Benutzereingaben in Pfaden |

## Betreiberhinweise
- **Nginx:** Der Pfad `wp-content/uploads/ahx-dms/` muss in der Serverkonfiguration gesperrt werden (z. B. `location ~* /uploads/ahx-dms/ { deny all; }`), da `.htaccess` dort nicht greift.
- Das Import-Verzeichnis (`uploads/ahx-dms/inbox`) sollte nur für den Scanner/Dienst beschreibbar sein.
- Regelmäßige Backups der Datenbank **und** des Verzeichnisses `uploads/ahx-dms` werden empfohlen.

## Meldung von Sicherheitslücken
Bitte Sicherheitsprobleme nicht öffentlich melden, sondern direkt an den Autor (GitHub-Repository, private Meldung).
