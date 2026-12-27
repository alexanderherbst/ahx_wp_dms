# Changelog – AHX DMS

Alle nennenswerten Änderungen dieses Projekts werden hier dokumentiert.

## Nicht veröffentlicht
### Behoben
- Die versteckte Dokumentdetailseite setzt ihren Titel vor dem WordPress-Admin-Header und vermeidet dadurch PHP-Deprecated- und Folge-Warnungen.

### Verbessert
- Frontend: Ordner und Unterordner werden durch verbundene Ordnersymbole als kompakt eingerückter Baum dargestellt. Unterordner lassen sich ein- und ausklappen; tiefe Strukturen bleiben horizontal scrollbar.
- Frontend (in Erprobung): Responsive Oberflächen mit klaren Auswahlzuständen, Tastaturfokus und zugänglicher Ladeanzeige für die Dokumentliste. Der äußere Rahmen und die sichtbare Archivüberschrift entfallen; der Pflichtfeldhinweis steht unter dem Ordnerbereich.
- Der Status geplanter Mailabrufe und der externe Endpunkt zeigen aggregierte Momentaufnahmen ungelesener Nachrichten; der lokale Monitor kann sie protokollieren.
- Dokumentliste und E-Mail-Archiv können nach veröffentlichten Dokumenten mit mindestens einer fehlgeschlagenen Version gefiltert werden.
- Fehlgeschlagene Versionen veröffentlichter Dokumente können von berechtigten Bearbeitern im Backend einzeln zur späteren Indizierung eingereiht werden.
- Die Backend-Dokumentdetailseite zeigt den Indizierungsstatus jeder Version und verlinkt EML-Dateien auf die geschützte Textvorschau.
- Die Indizierungswarteschlange setzt nach ausstehenden Fehlversuchen bei späteren Versionen fort und versucht ältere Einträge nach einem Umlauf erneut; neu eingehende Versionen verlängern den aktuellen Umlauf nicht.
- Die EML-Vorschau behält dekodierte Anhangsinhalte nicht mehr im Parserergebnis; die reguläre Importverarbeitung bleibt unverändert.
- EML-Dateien werden im Frontend als geschützte Textvorschau mit ausgewählten Kopfzeilen und Anhangsnamen angezeigt; der Originaldownload bleibt erhalten.
- Die Einstellungen zeigen bei erkanntem Apache den Status der `.htaccess` und erlauben das Anlegen einer fehlenden Schutzdatei; eine unabhängige Wirksamkeitsprüfung bleibt erforderlich.
- Ein Administrator-Dashboard zeigt zentrale Installations- und Serverinformationen.
- Ein separat zu übertragender Windows-Monitor prüft geplante zentrale Abrufe und protokolliert deren Ergebnisse lokal; Benachrichtigungen sind noch nicht enthalten.
- Geplante zentrale Mailabrufe zeigen ihren letzten Laufstatus mit Warnung bei überalterten oder möglicherweise unterbrochenen Läufen; parallele Gesamtläufe werden gesperrt.
- Alle zentralen Postfächer einschließlich des bisherigen ursprünglichen Postfachs werden gemeinsam unter **Zentrale Postfächer** verwaltet; allgemeine Einstellungen bearbeiten keine Postfachdaten mehr.
- Zentrale Postfächer: Ein deaktiviertes ursprüngliches Postfach blockiert nicht mehr die Bearbeitung einer passenden zusätzlichen Konfiguration; Doppelabrufe bleiben gesperrt und Konfliktmeldungen werden präzisiert.
- Allgemeine Einstellungen: Ein fehlgeschlagener Audit-Eintrag nach erfolgreichem Speichern wird ausdrücklich gemeldet; die Änderung bleibt gespeichert.
- E-Mail-Prüfung: Hinweis auf mögliche unregistrierte Dateien nach einem unterbrochenen Import ergänzt.
- Zentraler E-Mail-Abruf: Optionaler Wiederholschutz für neue Importe mit expliziter Prüfentscheidung; fehlende UIDVALIDITY wird bei ungeschütztem Import gemeldet.
- Ursprüngliches E-Mail-Postfach: Geänderte Verbindungsdaten erfordern erneute Passworteingabe; gespeicherte Passwörter können bei deaktiviertem Abruf ausdrücklich entfernt werden. Ungültige Socket-Ziele und fehlgeschlagene Einstellungsschreibvorgänge werden gemeldet.
- Zentrale E-Mail-Erfassung: Direkt identische Postfachkonfigurationen werden vor dem Abruf und beim Speichern zusätzlicher Postfächer abgewiesen; erkannte Cron-Fehler werden auch ohne Debug-Modus protokolliert.
- Zentrale E-Mail-Erfassung: Fehler bei Standardaufbewahrung oder den Erfassungs- und Mail-Audit-Einträgen verhindern eine Postfachänderung; bereits erstellte Dokumente und die Prüfmarkierung bleiben zur Klärung bestehen.
- Automatische Ablage: Reguläre Abgleiche setzen den Prüfstatus vor Ordneränderungen und lehnen mehrdeutige Dokument-Sichtbarkeit ab.
- Automatische Ablage: Beim Aufheben einer Ausnahme wird vor der Änderung ein Prüfstatus abgesichert, der bei Teilfehlern bestehen bleibt.
- Automatische Ablage: Berechtigte können eine angezeigte Pfadausnahme konfliktgeprüft aufheben und die Dokumentablage unmittelbar erneut abgleichen.
- Automatische Ablage: Die schreibgeschützte Dokumentvorschau kennzeichnet aktuelle Zielpfade, deren automatische Zuordnung manuell ausgenommen wurde.
- Automatische Ablage: Backend-Dokumentliste und E-Mail-Archiv kennzeichnen fehlgeschlagene Abgleiche und bieten einen Filter für markierte Einträge; die Dokumententypseite verlinkt beide Listen.
- Dokumententypen: Visueller Editor für mehrere Ablageregeln mit Ausgangsordnern, geordneten Ebenen und Strukturvorschau; bestehende Regelkennungen und ein JSON-Fallback bleiben erhalten.
- Frontend: Warnung bei ungespeicherten Dokumentänderungen, sichtbare Rechnungs- und Pflichtfelder, aktive und zurücksetzbare Filter, zusätzliche Angaben in der Dokumentliste, Checkboxen für Zuordnungen, mobile Navigation und aktionsnahe Rückmeldungen.
- Automatische Ablage: Feldverwalter sehen im Backend-Dokumenteditor eine schreibgeschützte Vorschau berechneter Ablagepfade, fehlender Quelldaten und vorhandener sichtbarer Ordner.
- Automatische Ablage: Gemeinsame typisierte Dokumente werden beim Erstellen, Speichern und bei relevanten REST-Zuordnungsänderungen anhand ihrer Regeln abgelegt. Fehlende sichtbare Ordner werden erstellt; Herkunft, manuelle Zuordnungen und manuelle Ausnahmen werden erhalten. Private Dokumente bleiben bis zur datenschutzsicheren Unterstützung privater leerer Ordner von der Automatik ausgenommen.
- Automatische Ablage: Bearbeiter können den Abgleich eines einzelnen gemeinsamen Dokuments unabhängig von einer Metadatenänderung erneut starten.
- Automatische Ablage: Feldverwalter können den Abgleich gemeinsamer Bestandsdokumente in Fortsetzungsstapeln mit höchstens 25 Dokumenten pro Anfrage starten; private Dokumente werden ausgeschlossen und Einzelfehler unterbrechen den Stapel nicht.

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
