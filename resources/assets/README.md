# Third-party files

Served by the package from `translations/assets/...` (see `src/AssetController.php`). Copied unchanged from the npm releases below; the jQuery and Bootstrap files match their published integrity hashes.

| File | Package | Version | Licence |
|------|---------|---------|---------|
| `js/jquery-3.7.1.min.js` | jquery | 3.7.1 | MIT |
| `css/bootstrap-3.4.1.min.css`, `js/bootstrap-3.4.1.min.js`, `fonts/glyphicons-halflings-regular.*` | bootstrap | 3.4.1 | MIT |
| `css/bootstrap-editable-1.5.1.css`, `js/bootstrap-editable-1.5.1.min.js`, `img/clear.png`, `img/loading.gif` | x-editable (bootstrap3-editable) | 1.5.1 | MIT |
| `js/jquery.tablesorter-2.31.3.min.js` | tablesorter | 2.31.3 | MIT or GPL |
| `js/sortable-1.15.7.min.js` (`Sortable.min.js`) | sortablejs | 1.15.7 | MIT |

`css/manager.css` and `js/manager.js` are the package's own.

To update one: download the new release, keep the version in the file name, change the list in `AssetController::FILES` and the script or style tag in `resources/views/super_layout.blade.php`.
