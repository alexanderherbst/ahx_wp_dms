# Roadmap – AHX DMS (ahx_wp_dms)

## Priorität: Produktivfähigkeit zentraler E-Mail-Postfächer

Vor anderen Erweiterungen zu bearbeiten; persönliche Importe bleiben separat deaktiviert. Eine Freigabe erfordert zusätzlich den Nachweis auf der konkreten Zielumgebung.

Für den geplanten Start sind ein Hosting-Anbieter, Linux mit nginx und IMAP-Anmeldung per Benutzername und Passwort beziehungsweise App-Passwort vorgesehen. Anbieter, konkrete IMAP-Implementierung und Anzahl der beteiligten Server sind noch offen. Der Zugriffsschutz des Dokumentenspeichers muss insbesondere auf der konkreten nginx-Installation unabhängig nachgewiesen werden.

1. **Importkonsistenz und Wiederholschutz:** Dauerhafte Nachrichtenidentität und Reservierung für zentrale Abrufe entwerfen und integrieren, einschließlich UIDVALIDITY, bestehenden Importen, Alias-/Konfigurationswechseln, Teilimporten, unterbrochenen Läufen, konkurrierenden Prozessen und expliziter administrativer Klärung. Keine rückwirkende Erkennung ohne belastbare Zuordnung versprechen.
2. **Nachrichtenverarbeitung:** Fehler bei Dokumentpersistenz, Aufbewahrung, Audit, Verknüpfungen und nachfolgenden IMAP-Aktionen gezielt prüfen und zuverlässig melden; Abbruchstellen und mehrteilige Nachrichten mit echten Datenbank-/IMAP-Integrationen testen. Aufbewahrungs- und Audit-Schreibfehler stoppen inzwischen die Postfachänderung und behalten die globale Prüfmarkierung.
3. **Zuverlässiger Betrieb:** Verarbeitung mehrerer Postfächer unter Laufzeitgrenzen, Wiederaufnahme, Sichtbarkeit von Fehlern und Rückständen, Alarmierung und überprüfbare Betriebsanleitung für Cron, Sperren, Backups und Wiederherstellung absichern.
4. **Kompatibilität und Last:** Authentifizierung und IMAP-Verhalten des tatsächlichen Zielservers sowie repräsentative MIME-Nachrichten, Anhänge, Limits, Last, Verbindungsabbrüche und TLS auf der Zielplattform testen; unterstützte und nicht unterstützte Fälle dokumentieren.
5. **Freigabe:** Dateischutz einschließlich ACLs, Datenschutz und Berechtigungen, Systemüberwachung sowie Wiederherstellung auf der Zielinstallation prüfen. Erst nach bestandenen Prüfungen und dokumentierten Restgefahren gezielt freigeben.

Bereits ergänzt: Direkt identische zusätzliche Postfächer werden auch bei deaktiviertem Eintrag abgewiesen. Ein passendes deaktiviertes ursprüngliches Postfach behindert das zusätzliche Postfach nicht; sein manueller Abruf und seine Aktivierung sind gesperrt. Aliaszugänge bleiben offen. Erkannte Cron- und Teilfehler werden auch ohne Debug-Modus protokolliert. Der letzte geplante Gesamtlauf wird mit Beginn, Abschluss und Summen angezeigt; veraltete oder möglicherweise unterbrochene Läufe sind beim Seitenaufruf erkennbar, eine aktive externe Überwachung bleibt erforderlich. Ein standardmäßig deaktivierter Wiederholschutz für neue zentrale Importe nutzt UIDVALIDITY und eine dauerhafte Reservierung; historische Importe, Aliaszugänge und fehlende UIDVALIDITY bleiben Grenzen.

Der Wiederholschutz wurde mit lokalem pymap über STARTTLS und implizites TLS einschließlich erneuter Ungelesen-Markierung, Beibehaltung und ausdrücklicher Freigabe geprüft. Separate WordPress-/MySQL-Prozesse testen Abbrüche vor Reservierung, vor Dokumentanlage und nach Import samt Prüfmarkierung und Wiederaufnahme. Beim Abbruch nach Dateiablage vor Dokumentanlage kann eine unregistrierte Datei verbleiben; eine automatische Bereinigung fehlt. Harte Systemabstürze und die Zielinstallation bleiben ungeprüft.

Auch beim ursprünglichen Postfach erfordern geänderte Verbindungsdaten ein erneut eingegebenes Passwort; das gespeicherte Passwort kann bei deaktiviertem automatischem Abruf ausdrücklich entfernt werden. Ungültige Socket-Ziele und fehlgeschlagene Einstellungsschreibvorgänge werden abgewiesen. Die aus Kompatibilitätsgründen bestehende unverschlüsselte Verbindungsoption darf nicht für vertrauliche Daten verwendet werden.

Die Verwaltung aller zentralen Postfächer einschließlich des ursprünglichen Eintrags ist unter **Zentrale Postfächer** zusammengefasst. Bestehende Daten und Abrufidentitäten werden dabei nicht automatisch migriert; Wiederholschutz und Prüfmarkierungsfreigabe bleiben allgemeine Einstellungen.

Ein separat zu übertragender Windows-Monitor kann den Cron-Endpunkt auslösen und Ergebnisse lokal protokollieren. Er wurde mit einem lokalen TLS-Testserver geprüft. E-Mail-Alarmierung, ein unabhängiger Watchdog und die konkrete Installation und Abnahme auf dem Zielserver fehlen weiterhin.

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
- Indextext wird atomar je Versionsschlüssel geschrieben; Fehler beim Lesen der Warteschlange und einzelner Versionen sowie beim Schreiben von Index, Status oder Audit werden protokolliert. Die reguläre Dokumentlöschung und parallele Indexläufe werden über gemeinsame Sperren koordiniert; veraltete Einträge werden erneut geprüft. Isolierte WordPress-/MySQL- und Unit-Tests prüfen unter anderem Schreibfehler, Wiederholung, veraltete Einträge und Sperrfreigabe. Transaktionale Auditierung und die Abstimmung mit externen Datenbank-/Dateizugriffen oder der Opt-in-Deinstallation bleiben offen.
- Ein gespeicherter Fortschrittszeiger und eine feste obere Versions-ID je Umlauf lassen spätere ausstehende Versionen trotz einzelner wiederholter Fehler an die Reihe kommen; neue Versionen verlängern den laufenden Umlauf nicht. Isolierte WordPress-/MySQL-Tests prüfen fünf fehlgeschlagene Einträge, nachfolgende erfolgreiche Einträge, Wiederaufnahme trotz neu eintreffender Versionen, fehlerhafte Zustands- und Grenzwertzugriffe sowie Sperrkonkurrenz. Große Rückstände und ausbleibende Cron-Läufe können die Rückkehr verzögern; als `failed` markierte Versionen werden nicht automatisch wiederholt.

## Phase 3 – E-Mail & Aufbewahrung (implementiert, Tests und Absicherung offen)
- IMAP-Abruf (eigener TLS-Socket-Client), verschlüsselte Zugangsdaten (libsodium)
- Modi (Anhänge/EML/beides), Verbleib (gelesen/löschen), Test-/Sofort-Abruf
- Aufbewahrungsfristen mit Löschschutz, täglicher Review-Cron, Review-Hinweis
- Zusatzfelder-Verwaltung (Text/Zahl/Datum/Auswahl)
- Eine dauerhafte Prüfmarkierung pausiert weitere Mail-Abrufe nach Importfehlern, ungewisser Postfachänderung oder Abbruch bis zur ausdrücklichen manuellen Prüfung. Sie zeigt die vom Server eindeutig gemeldete UIDVALIDITY oder deren Nichtverfügbarkeit an; der Abgleich erfolgt manuell. Nach Freigabe oder erneutem Ungelesen-Markieren können weiterhin Duplikate entstehen. Ein lokaler pymap-IMAP-Server wurde einschließlich STARTTLS und implizitem TLS getestet; weitere IMAP-Server, vollständige MIME-Unterstützung und Idempotenz stehen noch aus.
- FETCH-Antworten mit nicht eindeutig zuordenbarem Literal oder UID werden vor Import und Statusänderung abgelehnt; die bewusst begrenzte Antwortverarbeitung kann gültige Serverantworten mit zusätzlichen Attributen ablehnen.
- Ungültige oder doppelte UIDs in IMAP-Suchergebnissen werden vor der Nachrichtenverarbeitung zurückgewiesen; dies ersetzt keine dauerhafte Duplikaterkennung.
- Unvollständige IMAP-Protokollzeilen, ungültige Abschlussstatus und Schreibfehler werden nicht als erfolgreiche Postfachänderung behandelt. Bei unsicherer Bestätigung nach Import bleibt die Prüfmarkierung zur manuellen Prüfung bestehen.
- E-Mail-Zwischendateien werden ohne System-Temp-Fallback im gewählten Dokumentenspeicher erstellt und nach Möglichkeit entfernt. Zugriffsschutz, Windows-ACLs und gegebenenfalls verbliebene Dateien nach Prozessabbruch sind vom Betreiber zu prüfen.
- Die Standardaufbewahrung wird zentral für Upload, Mediathek-, Scanner- und E-Mail-Erfassung angewendet. Isolierte WordPress-Integrationstests prüfen die Standardfrist für HTTP-Upload, Mediathek-, Scanner-/Inbox- und E-Mail-Erfassung; der HTTP-Upload prüft zusätzlich den Löschschutz.
- Zusätzliche zentrale Postfächer können nach erfolgreichem Import in einen IMAP-Ordner verschoben werden (`UID MOVE`, sicherer UIDPLUS-Fallback). Ein fehlender Zielordner wird, soweit vom Server erlaubt, angelegt. Die pymap-Integration prüft das Anlegen und Verschieben; Socket-Tests prüfen vorhandene Ziele, Fehler und konkurrierende Erstellung.
- Ein externer HTTPS-POST-Endpunkt kann die aktivierten zentralen Mailkonten auslösen. Bearer-Secret ist einmalig sichtbar, nur als HMAC-Verifier gespeichert, rotierbar/widerrufbar und IP-rate-limitiert; Integrationstests prüfen HTTPS, Ausgabe und Widerruf.
- Zentrale Postfächer können Original-E-Mails bei vollständigem Import mit ihren Anhängen verknüpfen und separat anzeigen. Tests prüfen unter anderem mehrere Anhänge, Teilfehler, getrennte Suche und Berechtigungen; historische Importe werden nicht automatisch zugeordnet.

## Phase 4 – REST & Privacy ✅ (v0.1.0, PDF/QR offen)
- REST-API `ahx-dms/v1` (Dokumente, Versionen, Audit, Suche, Felder)
- Rate-Limiting auf ausgewählten Schreib-Endpunkten
- WP-Privacy-Exporter/-Eraser
- **Offen:** PDF-/QR-Deckblätter (Adapter-Schnittstellen vorhanden; Implementierung geplant)

## Phase 5 – Qualitätssicherung (teilweise durchgeführt, nicht abgeschlossen)
- PHPUnit, PHP-Lint und die isolierten REST-, Speicher-, Index-, Mail-, Privacy- und HTTP-Integrationen werden nach Änderungen erneut ausgeführt. Ein echter pymap-/TLS-Lauf einschließlich Zielordner-Verschiebung wurde zuvor erfolgreich ausgeführt; PHPCS war zuletzt lokal nicht verfügbar.
- Ein unauthentifizierter Direktabruf aus dem aktuellen Speicher wurde lokal mit Apache 2.4.65 und HTTP 403 blockiert. Das ersetzt keine Prüfung anderer Webserver oder Produktionskonfigurationen.
- Vollständiger Security-/A11y-/Performance-/Privacy-Review und systematische browserübergreifende Integrationstests sind weiterhin offen.
- Dokumentation der Limitationen (README.md)

## Virtuelle Ordner und Frontend (teilweise implementiert)
- Hierarchische virtuelle Ordner, Mehrfachzuordnung, geschützte REST-API und Shortcode `[ahx_dms]`.
- Ordnerbaum, Suche, Ordner- und Taxonomiefilter, Upload, Metadaten und aktive Zusatzfelder, Vorschau, Drag-and-drop und alternative Zuordnung implementiert; selten genutzte Funktionen sind in nativen aufklappbaren Bereichen gruppiert. Die Vorschau wird bei Dokumentauswahl direkt und bei ausreichender Breite rechts angezeigt.
- Die EML-Textvorschau behält dekodierte Anhänge nicht im Parserergebnis. Bei einem lokalen synthetischen Test mit vier je 3 MiB großen Base64-Anhängen sank der PHP-Spitzenspeicher des Parsers von 98 auf 80 MiB. Andere MIME-Strukturen und PHP-Konfigurationen können abweichen; die Verarbeitung ist nicht speicherbegrenzt.
- Das Frontend schützt ungespeicherte Dokumenteingaben beim Wechsel, zeigt aktive Filter und zusätzliche Listeninformationen, bietet Checkbox-Zuordnungen und direkte Pflichtfelder sowie eine mobile Navigation. Ein automatischer Entwurfspeicher ist nicht vorhanden.
- Ordner- und Termzuordnungsänderungen werden protokolliert; begrenzte Konfliktprüfung und Teilfehlerbehandlung sind implementiert.
- Ordnerlöschungen und die nativen Verwaltungsbildschirme für Kategorien, Schlagwörter und Korrespondenten sind auf Website-Administratoren beschränkt, damit private-only Begriffe nicht über direkte Term-ID-Abfragen offengelegt oder verändert werden. DMS-Benutzer können sichtbare Begriffe weiterhin über die geprüften DMS-Oberflächen zuordnen.
- Einzelne REST-Abläufe mit echtem WordPress und temporärer MySQL-Datenbank geprüft. Ein isolierter HTTP-Test prüft ausgewählte Cookie-/Nonce-/Rechtefälle, Datei-Upload, Download und Sicherheitsheader bei Vorschaufehlern. Einzelne Frontend-Abläufe und schmale Viewports wurden im integrierten Electron-/Chromium-Browser geprüft; eine PDF-Testdatei wurde zusätzlich im isolierten Microsoft Edge sichtbar dargestellt. Der integrierte Testbrowser stürzte bei der PDF-Anzeige ab. Systematische Browser-, Barrierefreiheits- und Sicherheitsprüfungen stehen aus.

## Mehrere Postfächer und persönliche Importe (teilweise implementiert)
- Die private Sichtbarkeit wird bei Dokumenterstellung, Core-Capabilities, DMS-Abfragen, REST-Einzelzugriffen, Admin-Detail-/Änderungswegen, Ordnerzuordnung und Downloads berücksichtigt. DMS-Leser ohne Löschrecht sehen nur veröffentlichte Dokumente; Papierkorbinhalte sind auf Benutzer mit `ahx_dms_delete` und Website-Administratoren begrenzt. Nicht veröffentlichte Dokumente können von Nichtadministratoren weder über Statusfilter/Statuszählungen noch über Suche, direkte Detail-/Versionspfade oder Downloads aufgerufen werden. Änderungen und neue Versionen sind auf veröffentlichte Dokumente beschränkt.
- Die globale Auditliste, direkte SQL-Suchzweige, DMS-Statuszählungen, objektbasierte und skalare Taxonomieabfragen sowie die Aufbewahrungsprüfliste filtern private Dokumente vor Zählung und `LIMIT`; historische Löschereignisse sind siteweiten Administratoren zugänglich. Die Ordner-REST-Liste blendet private-only Begriffe und deren Eltern-IDs aus; direkte Ordner- und Taxonomieänderungen per erratener ID werden abgewiesen. Audit-Privacy-Exporte umfassen gespeicherte Details und optional gespeicherte IP-Adressen; Datenbankfehler bei Export und Anonymisierung werden gemeldet statt als Erfolg gewertet. Die Statusgrenzen für Papierkorb und REST-Abfragen sind durch isolierte WordPress-/MySQL- und HTTP-Tests abgedeckt. Der vollständige Zugriffspfad-Review bleibt offen. Import-Verzeichnis, Mediathek und zentrale Mailabrufe verwenden weiterhin den gemeinsamen Standard; der persönliche Mailimport bleibt bis zum Abschluss der Prüfung deaktiviert.
- Der IMAP-Client bietet eine Suche nach allen Nachrichten und einen UIDVALIDITY-geprüften Abruf einzelner Nachrichten.
- Zusätzliche zentrale automatische Postfächer sind implementiert; das bisherige Postfach und seine globale Prüfmarkierung bleiben bestehen. Die gemeinsame Sperre pausiert bei einem Prüfbedarf sämtliche Postfächer. Die sequentielle Cron-Verarbeitung ist durch die Laufzeit des PHP-Prozesses begrenzt; weitere Server und Produktionsbedingungen sind noch zu prüfen.
- Ein HTTPS-Endpunkt mit Bearer-Secret ermöglicht einen externen Trigger über cron-job.org; der Secret-Verifier wird nicht im Klartext gespeichert. Ausgewählte zentrale Postfächer können importierte Nachrichten in IMAP-Zielordner verschieben und fehlende Ziele anlegen. Andere IMAP-Server und Produktionsbedingungen sind noch zu prüfen.
- Die persönliche Postfachkonfiguration, ein schreibgeschützter Verbindungstest, eine Nachrichtenübersicht mit Ungelesenfilter und Pagination sowie eine an Benutzer, Sitzung, Postfach und UIDVALIDITY gebundene Detailansicht mit Anhangsliste sind implementiert; Importoptionen sind derzeit wirkungslos.
- Atomare Nachrichtenreservierungen werden optional für zentrale Importe verwendet. Persönliche Reservierungen haben Datenschutzexport und begrenzte Datenschutzlöschung; der persönliche Import und dessen Freigabeoberfläche bleiben offen.
- Schema-Upgrades prüfen die erforderlichen Spalten und eindeutigen Schlüssel aller Plugin-Tabellen, bevor die Datenbankversion gespeichert wird. Die Prüfung umfasst nicht sämtliche Datentypen, Indizes oder vorhandenen Datensätze.
- Beim Entfernen von Benutzern werden persönliche Postfacheinstellungen websitebezogen gelöscht und Reservierungsreferenzen anonymisiert, während aktive Duplikatsperren erhalten bleiben. Fehler beim nicht abbrechbaren WordPress-Löschvorgang werden protokolliert; administrative Nachbearbeitung für den späteren Import fehlt.
- Offen: persönlicher Import der ausgewählten Nachricht mit Sichtbarkeitswahl, vollständige Prüfung der privaten Dokumentberechtigungen, wirksamer persönlicher Postfachstatus und dauerhafte Wiederholsperre mit ausdrücklicher Freigabe.

## Geplante Erweiterungen (Backlog)

- Ablageregeln können auf der Dokumententypseite visuell erstellt, sortiert und entfernt werden; eine Strukturvorschau und ein JSON-Fallback ohne JavaScript sind vorhanden. Ein gezielter Chromium-Test prüft Bearbeitung, Grenzen und den Erhalt unbekannter Regeln; systematische browserübergreifende und Barrierefreiheitstests stehen aus.
- Backend-Dokumentliste und E-Mail-Archiv kennzeichnen und filtern gespeicherte Fehlermarkierungen des Ablageabgleichs; die Dokumententypseite bietet Links zu beiden Ansichten. Die Übersicht unterliegt den Leserechten und erfasst keine Fehler ohne erfolgreich gespeicherte Markierung.
- Die Backend-Ablagevorschau kennzeichnet Ausnahmen für aktuell berechnete Pfade. Berechtigte können eine angezeigte Ausnahme konfliktgeprüft aufheben und den Dokumentabgleich auslösen; Audit- und Abgleichfehler nach der Aufhebung werden ausdrücklich gemeldet. Historische oder unvollständige Ausnahme-Pfade sind weiterhin nicht verwaltbar; die Änderung ist nicht transaktional.
- Vor dem Aufheben einer Ausnahme wird der Prüfstatus gespeichert und überprüft; Teilfehler lassen ihn grundsätzlich bestehen. Getestet sind verweigerte Statusschreib- und -lesevorgänge, Audit-/Zuordnungsfehler, fehlgeschlagenes Entfernen des Status und das gezielte Beenden eines isolierten PHP-Prozesses nach der Ausnahmeänderung. Harte Prozessabbrüche, Stromausfälle und externe Schreibzugriffe sind nicht integriert getestet.
- Reguläre Abgleiche sichern den Prüfstatus vor Ordner-/Herkunftsänderungen ab und weisen mehrdeutige Sichtbarkeitswerte zurück. Ein isolierter Test beendet einen PHP-Prozess nach Ordnererstellung und prüft Markierung und erneuten Abgleich. Zuvor gespeicherte Dokumentmetadaten, harte Prozessabbrüche, Stromausfälle und externe Änderungen bleiben nicht transaktional beziehungsweise nicht getestet.
- Automatische Ablage (R-02.7, teilweise aktiviert): Gemeinsame typisierte Dokumente werden beim Erstellen und Speichern abgeglichen. Der Materialisierer erstellt fehlende sichtbare Zielordner, speichert regelbezogene Herkunft und aktualisiert Zuordnungen, ohne manuelle Verknüpfungen zu entfernen. Manuelles Verknüpfen und Entfernen über die Folder-API wird in Herkunft beziehungsweise Ausnahmen übernommen. Dokument-, Primärkorrespondenten- und geprüfte Taxonomieänderungen lösen den Abgleich aus. Fehler beim Erstellen werden als Ablagehinweis am Dokument vermerkt; bei Updatefehlern wird explizit gemeldet, dass die Metadaten bereits gespeichert sein können. Bearbeiter können den Abgleich eines einzelnen gemeinsamen Dokuments unabhängig von einer Metadatenänderung erneut starten. Feldverwalter können veröffentlichte gemeinsame Bestandsdokumente in Fortsetzungsstapeln mit höchstens 25 Einträgen pro Anfrage abgleichen; private Dokumente werden ausdrücklich ausgeschlossen. Private Dokumente bleiben bis zum Schutz leerer privater Zwischenordner von der Automatik ausgenommen. Eine vollständige Status-/Ausnahmeoberfläche und vollständige Nebenläufigkeits-, Privacy- und Performanceprüfungen stehen aus.
- Dokumententypen (R-02.5): Implementierung und isolierte WordPress-/REST-Tests vorhanden. Interaktive Backend-/Frontend-Prüfung und weitere Fehler- und Nebenläufigkeitstests stehen noch aus; Metadatenänderungen sind nicht transaktional.
- Rechnungsfelder (R-02.6): Ausdrückliche konfliktgeprüfte Einrichtung, Zahlungsstatus und ein für mehrere Auswahlwerte bedingtes Ausgleichsdatum sind implementiert. Bei neuer Einrichtung ist das Datum bei Teil- und Vollzahlung Pflicht; bestehende Bedingungen werden nicht automatisch angepasst. Der IBAN-Zusatzfeldtyp prüft allgemeinen Aufbau und Prüfziffer lokal; länderspezifische Formate stehen aus. Zusatzfelder sind standardmäßig global sichtbar und können bei anderen Typen ausgeblendet werden.
1. **PDF-/QR-Deckblätter** (FPDF + phpqrcode lokal, hinter vorhandenen Adaptern)
2. **OCR-Anbindung** (lokales Tesseract über `ahx_dms_text_extractors`-Filter, optional via ahx_wp_ocr)
3. ELO-ähnliche Frontend-Ansicht vervollständigen und integriert prüfen (R-03.1, R-03.3–R-03.5)
4. MSG-Textextraktion (Outlook-Binärformat)
5. Export (ZIP-Sammelexport, CSV-Metadatenliste)
6. Feinere Rechte pro Kategorie/Dokument
7. E-Mail-Regelwerk (Absender → Kategorie-Mapping)
8. Konfigurierbarer Speicherort und kopierende Migration implementiert; isolierte WordPress-/MySQL-Integration prüft Kopie, Hash, Quellerhalt und Schutzdateien am Ziel. Ein unauthentifizierter Direktabruf einer temporären, harmlosen Testdatei im aktuellen Speicher wurde lokal unter WAMP/Apache 2.4.65 mit HTTP 403 abgewiesen. IIS/nginx und abweichende Produktionskonfigurationen bleiben separat zu prüfen (R-02.1, R-02.4).
