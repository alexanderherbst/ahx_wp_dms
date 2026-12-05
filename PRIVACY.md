# Datenschutz – AHX DMS

## Grundsätze
- Das Plugin arbeitet vollständig lokal auf dem WordPress-Server. Es werden **keine** Daten an Dritte, externe APIs, CDNs oder Tracker übertragen.
- Die einzige ausgehende Verbindung ist der **optionale**, vom Betreiber konfigurierte IMAP-Abruf des eigenen Postfachs.

## Verarbeitete personenbezogene Daten
1. **Dokumentinhalte und Metadaten:** Hochgeladene Unterlagen können personenbezogene Daten enthalten. Verantwortlich für deren Rechtmäßigkeit ist der Betreiber.
2. **Audit-Trail:** Benutzer-ID, Zeitpunkt (UTC) und Aktion. Die IP-Adresse wird **nur** gespeichert, wenn die Option „IP-Adresse in Audit-Einträgen speichern“ aktiviert wurde (Standard: aus).
3. **IMAP-Zugangsdaten:** Benutzername im Klartext (Option), Passwort verschlüsselt (libsodium) in der Datenbank.

## Rechte betroffener Personen (WordPress-Privacy-Tools)
- **Export:** Der Exporter „AHX DMS audit log“ liefert alle Audit-Einträge eines Benutzers (Werkzeuge → Personenbezogene Daten exportieren).
- **Löschung:** Der Eraser anonymisiert die Benutzerreferenz in Audit-Einträgen (Aktionen bleiben ohne Personenbezug erhalten, um die Nachvollziehbarkeit des Archivs zu wahren).

## Aufbewahrung & Löschung
- Dokumente unterliegen optional Aufbewahrungsfristen; nach Ablauf erscheinen sie in einer Review-Liste und können endgültig gelöscht werden (Dateien, Index-Inhalte und Versionen werden dabei entfernt; Audit-Einträge bleiben).
- Bei Deinstallation werden Daten **nur** nach explizitem Opt-in gelöscht.

## Empfehlungen für Betreiber
- Zugriff auf das DMS auf die nötigen Benutzer beschränken (Rollen `ahx_dms_manager`/`ahx_dms_user`).
- IP-Speicherung nur aktivieren, wenn dafür eine Rechtsgrundlage besteht; den Eintrag in der Datenschutzerklärung ergänzen.
- Backups des Verzeichnisses `uploads/ahx-dms` unterliegen denselben Schutzpflichten wie das DMS selbst.
