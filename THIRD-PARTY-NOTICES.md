# Third-Party Notices – AHX DMS

Alle Bibliotheken sind lokal gebündelt, führen keine Netzwerkzugriffe aus, sind hinter Adapter-Schnittstellen isoliert und werden nur geladen, wenn sie benötigt werden.

## smalot/pdfparser v2.12.0
- **Zweck:** Textextraktion aus PDF-Dateien für den Volltextindex.
- **Ort:** `lib/pdfparser/` (Quellcode + Lizenz), geladen ausschließlich durch den Adapter `AHX\DMS\Indexing\PdfExtractor` beim Indizieren einer PDF-Datei.
- **Lizenz:** GNU Lesser General Public License v3.0 (LGPL-3.0) – kompatibel mit der Distribution dieses Plugins unter GPL-2.0-or-later (Nutzung unter den Bedingungen der GPLv3). Lizenztext: `lib/pdfparser/LICENSE.txt`.
- **Quelle:** https://github.com/smalot/pdfparser
- **Änderungen:** Keine Quellcode-Änderungen. Der Composer-Autoloader wurde durch einen minimalen lokalen PSR-4-Autoloader (`lib/pdfparser/autoload.php`) ersetzt. Das optionale `symfony/polyfill-mbstring` wird nicht gebündelt, da die PHP-Erweiterung `mbstring` vorausgesetzt wird.
- **Austauschbarkeit:** Über das Interface `AHX\DMS\Indexing\TextExtractorInterface` und den Filter `ahx_dms_text_extractors` ohne Änderung des Domänenmodells ersetzbar.

*Keine weiteren Laufzeit-Abhängigkeiten von Drittanbietern.*
