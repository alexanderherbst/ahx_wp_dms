# Anforderungen – AHX DMS (ahx_wp_dms)

Abgestimmter Funktionsumfang (Befragung vom 05.12.2025). Status: A = abgenommen.

## Entwicklungsübersicht
- Offene AHX-DMS-Haupt- und Unterthemen sind in AHX WP GitHub für Administratoren schreibgeschützt mit Umsetzungsstatus statt Prozentangabe sichtbar. Die Ansicht liest unmittelbar markierte Roadmap-Einträge und die bekannten Limitationen der README; eine separate Themendatei und GitHub-Issues sind keine Datenquelle.

## R-01 Grundlagen
- **R-01.1 (A)** WordPress-Plugin `ahx_wp_dms`, Anzeigename „AHX DMS“, Textdomain `ahx-wp-dms`, GPL-2.0-or-later, Version 0.1.0, Autor Alexander Herbst, keine Author-URI.
- **R-01.2 (A)** Zielumgebung: WP ≥ 7.0, PHP ≥ 8.3, MySQL ≥ 8.0 / MariaDB ≥ 10.6, aktuelle Browser.
- **R-01.3 (A)** Keine externen Dienste/APIs/CDNs; alle Assets lokal; kein Build-Tooling auf dem Produktivserver.
- **R-01.4 (A)** Alle UI-Strings übersetzbar; deutsche Übersetzung wird mitgeliefert; POT-Template vorhanden.
- **R-01.5 (A)** `ahx_wp_core` darf als Basis genutzt werden (Logging); Plugin bleibt ohne Core funktionsfähig.
- **R-01.6 (A)** Ein Dashboard im Backend zeigt Website-Domain, Plugin- und WordPress-Version, Umgebungstyp, Zeitzone, Server-Hostname, Webserver-, PHP- und Datenbankversion sowie die Upload-Grenze. Es ist WordPress-Administratoren vorbehalten und gibt keine Zugangsdaten oder Dateipfade aus.

## R-02 Speicherung & Datenmodell
- **R-02.1 (A)** Der Speicherort der Dokumente ist in den Einstellungen festlegbar. Er muss gegen direkten Webzugriff geschützt sein; bevorzugt ist ein hierfür geprüftes Verzeichnis außerhalb aller öffentlich erreichbaren Web-Verzeichnisse. Auslieferung erfolgt über den rechtegeprüften Download-Controller.
- **R-02.1 (Ergänzung)** Bei gemeldetem Apache zeigen die Einstellungen den lokalen `.htaccess`-Status. Fehlende AHX-DMS-Regeln können dort berechtigt angelegt werden; vorhandene abweichende Dateien bleiben unverändert. Die Wirksamkeit der Webserversperre ist unabhängig nachzuweisen.
- **R-02.4 (A)** Beim Wechsel des Speicherorts werden bestehende Dateien kontrolliert übertragen und überprüft. Bei Fehlern dürfen Dokumente weder verloren gehen noch unzugänglich werden.
- **R-02.2 (A)** Hybrid-Datenmodell: CPT `ahx_dms_doc` + Postmeta; eigene Tabellen für Versionen, Audit, Volltext, Felddefinitionen.
- **R-02.3 (A)** SHA-256-Hash je Dateiversion, Duplikat-Hinweis beim Erfassen.
- **R-02.5 (A, offen)** Dokumententypen und ihre Regeln für Standardmetadaten und Zusatzfelder sind frei konfigurierbar. Ein Typ kann einen manuell bearbeitbaren Titel oder eine Vorlage mit Feldplatzhaltern für den gespeicherten Titel verwenden, der auch in Listen erscheint. Für den Typ Rechnung ist die Referenz Pflicht; der Titel wird aus „Rechnung“ und Referenz gebildet, Betrag und Währung sind verfügbar. Bei anderen Typen sind Betrag und Währung nicht erforderlich und können ausgeblendet werden. Vorhandene und automatisch importierte Dokumente bleiben zunächst nicht zugeordnet und behalten ihre bisherigen Felder. Beim Typwechsel ausgeblendete Werte werden nicht gelöscht. Änderungen an Typregeln gelten für bestehende Zuordnungen beim nächsten Bearbeiten, nicht rückwirkend durch eine Massenänderung.
- **R-02.6 (A, teilweise)** Rechnungen erhalten nach ausdrücklicher Einrichtung die Zusatzfelder Zahlungsstatus (offen, teilweise bezahlt, bezahlt), Ausgleichsdatum, IBAN und Bank. Bestehende Rechnungen erhalten keinen Status automatisch. Bei neuer Einrichtung ist das Ausgleichsdatum für Teil- und Vollzahlung Pflicht; bestehende Bedingungen bleiben unverändert und können entsprechend angepasst werden. IBAN und Bank sind optional; IBANs sind lokal auf Format und Prüfziffer zu prüfen. Der IBAN-Zusatzfeldtyp prüft bislang nur den allgemeinen Aufbau und die Prüfziffer; länderspezifische Formate fehlen. Zusatzfelder sind standardmäßig auch bei anderen Dokumenten sichtbar und können für andere Typen ausgeblendet werden.
- **R-02.7 (A, teilweise)** Je Dokumententyp können mehrere automatische Ablageregeln mit Ausgangsordner, geordneten Ebenen und geeigneten Datenquellen als geprüfte JSON-Konfiguration gespeichert werden; referenzierte Zusatzfelder und Ausgangsordner werden gegen unbeabsichtigtes Entfernen geschützt. Ein Hauptkorrespondent ist im Backend und Frontend wählbar. Gemeinsame typisierte Dokumente werden beim Erstellen und Speichern abgeglichen; fehlende Unterordner werden angelegt, automatische Zuordnungen anhand ihrer Herkunft aktualisiert, manuelle Zuordnungen erhalten und manuelle Entfernungen als dokumentbezogene Ausnahmen gespeichert. Fehlen erforderliche Angaben, bleiben bisherige automatische Ablagen erhalten. Private Dokumente werden noch nicht automatisch abgelegt, damit leere private Pfade keine Ordnernamen offenlegen. Im Backend-Dokumenteditor können Feldverwalter eine schreibgeschützte Pfadvorschau öffnen; Bearbeiter können den Abgleich für ein einzelnes gemeinsames Dokument unabhängig von einer Metadatenänderung starten. Feldverwalter können veröffentlichte gemeinsame Bestandsdokumente in Fortsetzungsstapeln mit höchstens 25 Einträgen pro Anfrage abgleichen; private Dokumente sind ausgeschlossen. Unvollständige Regeln weisen fehlende Angaben aus, und verborgene Ordner werden nicht von nicht vorhandenen unterschieden. Eine vollständige Status-/Ausnahmeverwaltung fehlt. Teilfehler werden über REST und einen Dokumentstatus gemeldet; vollständige Fehler-, Nebenläufigkeits- und Datenschutzprüfung steht noch aus.
- **R-02.7 (Ergänzung)** Markierte fehlgeschlagene Ablageabgleiche sind im Backend für lesbare veröffentlichte Dokumente beziehungsweise archivierte E-Mails filterbar und in den Listen gekennzeichnet. Die Anzeige ersetzt keine vollständige Status- oder Ausnahmeverwaltung und erfasst keine Fehler, deren Markierung nicht gespeichert werden konnte.
- **R-02.7 (Ergänzung)** In der berechtigungsgeschützten Vorschau werden aktuelle Zielpfade mit gespeicherter Ausnahme gekennzeichnet. Historische und wegen fehlender Daten nicht berechnete Pfade werden nicht als vollständige Ausnahmeliste angezeigt; manuelle Zuordnungen bleiben unabhängig von der Ausnahme bestehen.
- **R-02.7 (Ergänzung)** Berechtigte können angezeigte Ausnahmen für gemeinsame veröffentlichte Dokumente konfliktgeprüft aufheben und dadurch den Dokumentabgleich auslösen. Die Aufhebung gilt für sämtliche Regeln desselben Pfades; Teilfehler sind offenzulegen.
- **R-02.7 (Ergänzung)** Vor dem Aufheben einer Ausnahme wird ein Prüfstatus gespeichert und verifiziert; ohne bestätigten Status erfolgt keine Ausnahmeänderung. Nach erfolgreichem Abgleich wird er entfernt, bei Teilfehlern bleibt er grundsätzlich bestehen. Der Status ersetzt keine transaktionale Auditierung.
- **R-02.7 (Ergänzung)** Auch reguläre Abgleiche sichern den Prüfstatus vor der ersten Änderung an Ordnern oder Ablageherkunft ab. Mehrdeutige oder nicht lesbare Sichtbarkeit verhindert die automatische Ablage; bereits zuvor gespeicherte Dokumentmetadaten werden nicht transaktional eingeschlossen.
- **R-02.8 (A)** Ablageregeln können im Dokumententyp-Editor visuell mit Ausgangsordner, Datenquellen und sortierbaren Ebenen erstellt und bearbeitet werden. Mehrere Regeln sind möglich; vorhandene Regelkennungen bleiben erhalten. Ohne JavaScript oder bei nicht unterstützter Struktur bleibt die bestehende JSON-Eingabe verfügbar.

## R-03 Nutzung & Rechte
- **R-03.1 (A)** Neben dem bestehenden WP-Admin-Backend ist eine ELO-ähnliche Frontend-Ansicht für angemeldete, entsprechend berechtigte Benutzer bereitzustellen.
- **R-03.2 (A)** Rollen `ahx_dms_manager` (alles) und `ahx_dms_user` (lesen/erfassen/bearbeiten); Administratoren haben alle Rechte; eigene Capabilities.
- **R-03.3 (A)** Die Frontend-Ansicht bietet einen hierarchischen Ordnerbaum, eine Dokumentliste und virtuelle Mehrfachzuordnungen: Ein Dokument kann in mehreren Ordnern erscheinen, ohne seine physische Datei zu vervielfältigen. Änderungen und Versionen gelten für dasselbe Dokument.
- **R-03.4 (A)** Die Ansicht bietet Drag-and-drop, Vorschau für unterstützte Dateitypen, Upload, Metadatenbearbeitung sowie Suche und Filter. Drag-and-drop erstellt eine zusätzliche Zuordnung; das Entfernen einer Zuordnung löscht nicht das Dokument.
- **R-03.4 (Ergänzung)** Gespeicherte EML-Dateien können berechtigte Benutzer als Text mit ausgewählten Kopfzeilen und Anhangsnamen in der Vorschau lesen; der Download bleibt die Originaldatei.
- **R-03.5 (A)** Nur leere Ordner dürfen gelöscht werden. Zunächst gelten die vorhandenen DMS-Rollen und -Rechte; eigene Ordnerrechte sind nicht vorgesehen.
- **R-03.6 (A)** Das Frontend warnt vor dem Verwerfen ungespeicherter Dokumentmetadaten und Zuordnungen, zeigt angewendete Filter und aussagekräftige Listeninformationen, erleichtert Rechnungs- und Pflichtfelder sowie mobile Navigation und meldet das Ergebnis nahe der jeweiligen Aktion.
- **R-03.7 (A, in Erprobung)** Die JavaScript-unterstützte Frontend-Ansicht erhält eine moderne, responsive Gestaltung mit klar unterscheidbaren Arbeitsbereichen und Auswahlzuständen. Die Dokumentliste zeigt während laufender Anfragen ihren Ladezustand auch für assistive Technologien; bestehende Funktionen und Berechtigungen bleiben erhalten.
- **R-03.6 (A, teilweise)** Browser-, Admin- und REST-Datei-Uploads unterstützen bereits die Sichtbarkeitswahl mit Eigentümerbindung bei der Erstellung. Beim persönlichen E-Mail-Import muss die Wahl ebenfalls verfügbar sein; private Dokumente sind nur für den importierenden Benutzer und berechtigte Administratoren zugänglich, auch indirekte Zugriffe und Metadaten dürfen diese Grenze nicht umgehen.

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
- **R-08.2 (A)** Überwachtes Import-Verzeichnis unter dem DMS-Speicherort mit Cron-Import (z. B. Scanner-Ablage), manuell auslösbar.
- **R-08.3 (A)** Import aus der WordPress-Mediathek (Kopie).
- **R-08.4 (A)** E-Mail-Postfach-Abruf per IMAP (priorisiert): SSL/STARTTLS, verschlüsselte Zugangsdaten, Modi (Anhänge/EML/beides), Verbleib (gelesen/löschen/verschieben in einen IMAP-Zielordner mit Anlegen eines fehlenden Zielordners), Test- und Sofort-Abruf.
- **R-08.4 (Ergänzung)** Für das ursprüngliche Postfach darf ein gespeichertes Passwort bei Änderung von Server, Port, Verschlüsselung oder Benutzername nicht ohne erneute Eingabe übernommen werden. Bei deaktiviertem automatischem Abruf kann es ausdrücklich entfernt werden; fehlerhafte Einstellungsänderungen und Schreibfehler müssen gemeldet werden.
- **R-08.4 (Ergänzung)** Kann ein Audit-Eintrag nach dem Speichern allgemeiner Einstellungen nicht erstellt werden, muss die bereits erfolgte Änderung mit einer ausdrücklichen Warnung gemeldet werden; ein Rollback ist nicht vorgesehen.
- **R-08.4 (Ergänzung, teilweise)** Ein ausdrücklich aktivierter Wiederholschutz für neue zentrale Importe pausiert bei bereits reservierten ungelesenen Nachrichten vor FETCH zur manuellen Prüfung. Berechtigte entscheiden, ob die Sperre bleibt oder erneuter Import erlaubt wird. Ohne gültige UIDVALIDITY ist der Import ungeschützt mit Warnung erlaubt. Historische Importe und Aliaszugänge werden nicht rückwirkend erkannt; Zielumgebung und weitere Fehlerszenarien bleiben zu prüfen.
- **R-08.5 (A, teilweise)** Mehrere zentral verwaltete Postfächer für den automatischen Import; zusätzlich ein persönlich verwaltetes IMAP-Passwort-Postfach je Benutzer mit frei wählbarem Server. Persönliche Konfiguration und Verbindungstest sind verfügbar; der persönliche Import fehlt noch.
- **R-08.5 (Ergänzung)** Alle vorhandenen zentralen Postfächer einschließlich des ursprünglichen Postfachs sind unter **Zentrale Postfächer** anzuzeigen und zu verwalten. Unter allgemeinen Einstellungen dürfen keine zentralen Postfächer erfasst oder bearbeitet werden; bestehende Abrufkonfigurationen bleiben ohne automatische Migration erhalten.
- **R-08.5 (Ergänzung, teilweise)** Direkt identische zusätzliche Postfachkonfigurationen werden auch bei deaktivierten Einträgen abgelehnt. Ein deaktiviertes ursprüngliches Postfach darf ein passendes zusätzliches Postfach nicht blockieren, darf aber bei vorhandener passender zusätzlicher Konfiguration weder aktiviert noch manuell abgerufen werden. Konfliktmeldungen sollen die andere Konfiguration benennen. Aliaszugänge zum selben physischen Postfach bleiben manuell zu vermeiden. Erkannte Fehler geplanter Abrufe müssen auch ohne Debug-Modus protokolliert werden; eine Überwachung ausgebliebener Läufe steht aus.
- **R-08.7 (A)** Zentrale Mailabrufe müssen über einen externen HTTPS-Cron-Aufruf mit einmalig ausgegebenem, rotierbarem und widerrufbarem Bearer-Secret auslösbar sein; der Endpoint liefert aggregierte Ergebnisse ohne Mailbox-Zugangsdaten.
- **R-08.7 (Ergänzung, teilweise)** Geplante Gesamtläufe müssen überlappungsfrei sein und ihren letzten Beginn und Abschluss mit aggregierten Ergebnissen lokal anzeigen. Über eine Stunde alte oder zukünftige Zeitpunkte sowie möglicherweise unterbrochene Läufe müssen erkennbar sein. Eine offene Prüfmarkierung muss auch ohne aktivierte Postfächer eine Überprüfung melden. Eine aktive externe Alarmierung und Laufhistorie sind nicht implementiert.
- **R-08.7 (Ergänzung, teilweise)** Ein separat betriebener Windows-Monitor kann den Cron-Endpunkt auslösen, Status und erwartete Anzahl auswerten und Ergebnisse lokal protokollieren. Nach ungewisser Antwort erfolgt der nächste Versuch erst zum nächsten geplanten Termin. E-Mail-Alarmierung und unabhängige Überwachung des Monitoring-Rechners fehlen.
- **R-08.6 (A, teilweise)** Im persönlichen Postfach alle Nachrichten anzeigen, mit Filter für ungelesene; einzelne Nachrichten auswählen und deren Anhänge gemeinsam importieren. Der Postfachstatus nach dem Import ist je persönlichem Postfach einstellbar. Ein erneuter Import derselben Nachricht ist bis zur ausdrücklichen Freigabe gesperrt. Die schreibgeschützte Übersicht und eine Detailansicht der ausgewählten Nachricht sind verfügbar; Import und Wiederholsperre fehlen noch.
- **R-08.8 (A)** Für zentrale Postfächer kann beim gemeinsamen Import von E-Mail und Anhängen die E-Mail separat archiviert und mit allen Anhängen verknüpft werden. Anhänge bleiben in der Dokumentenliste; berechtigte Benutzer können die ursprüngliche E-Mail aus den Details und einer eigenen Ansicht öffnen. E-Mails ohne Anhang bleiben regulär sichtbar. Bereits importierte Dokumente werden nicht ohne eindeutige Zuordnung verändert.

## R-09 PDF/QR
- **R-09.1 (A)** Serverseitige PDF-/QR-Erzeugung (Deckblätter) erst in späterer Phase; Adapter-Schnittstellen ab Start vorhanden.

## R-10 Sicherheit (Querschnitt)
- **R-10.1 (A)** Nonces, Capability-Checks, Prepared Statements, Output-Escaping, Input-Sanitization, CSRF-/XSS-/SQLi-/IDOR-Schutz, Rate-Limiting auf Schreib-Endpunkten, kein eval/unserialize, kontrollierte Dateierstellung, sichere Downloads, keine Stacktraces für Besucher.

## R-11 Datenschutz
- **R-11.1 (A)** Keine Datenübertragung an Dritte; IP-Speicherung im Audit nur Opt-in; WP-Privacy-Exporter/-Eraser für Audit-Benutzerbezüge; Uninstall löscht Daten nur nach Opt-in.

## R-12 Entwicklung & Repo
- **R-12.1 (A)** Entwicklungsdateien (Tests, Tools, Linter-Konfiguration) verbleiben lokal; `.gitignore`/`.gitattributes` steuern den GitHub-Umfang.
- **R-12.2 (A)** Dokumentation: DECISIONS.md, ROADMAP.md, REQUIREMENTS.md, TRACEABILITY.md, SECURITY.md, PRIVACY.md, CHANGELOG.md, THIRD-PARTY-NOTICES.md, README.md.
