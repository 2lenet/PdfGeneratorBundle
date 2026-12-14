# Copy the templates from one platform to another

The admin screen exports all the templates to a zip archive, and imports such an archive on another platform
(`Lle\PdfGeneratorBundle\Transfer\ModelTransfer`).

| Route | Role | |
|---|---|---|
| `lle_pdf_generator_models_export` (GET `/pdfmodel/archive`) | `ROLE_PDFMODEL_EXPORT` | Downloads `pdf-templates-<host>-<date>.zip` |
| `lle_pdf_generator_models_import` (POST `/pdfmodel/archive`) | `ROLE_PDFMODEL_IMPORT` | Imports the `archive` file (CSRF token `_token`, id `ModelTransferController::CSRF_TOKEN_ID`), then redirects to the referer with a message |

The archive contains:

| Entry | |
|---|---|
| `pdfmodel.json` | The rows of the templates table, **read by the import** |
| `pdfmodel.sql` | The same rows as SQL (`DELETE` then `INSERT`), to read or import by hand. **Never executed by the import** |
| `pdfmodel/` | The files of the templates, taken from `lle_pdf_generator.path`: the files named by the `path` column of the rows (`.docx`, `.template.json`…) and the library folders `assets/` and `fonts/` (hidden files excluded) |

The export leaves out the files that the import would refuse (other extensions), so an archive made by the export can
always be imported.

The other files of `lle_pdf_generator.path` (generated PDFs, uploads of other entities…) are **not exported, and not
touched by the import**.

**The import replaces all the templates**:

- the table is emptied then filled with the rows of the archive (ids kept). A column of the archive that the table
  does not have (archive of another version) is ignored, and the final message names it;
- the files of the old templates (named by their `path`) and the `assets/` and `fonts/` folders are replaced by those
  of the archive. A file of the target that the archive would overwrite is replaced too.

Before writing anything, the import checks the archive and refuses:

- a missing or unknown `pdfmodel.json`;
- a path with `..`, absolute, or with a hidden element;
- a file that is neither named by a row of the archive nor in `assets/` or `fonts/`;
- a file of a template that is not a valid `.docx` (zip archive with `word/document.xml`, without external reference,
  see [Word templates](word-to-pdf.md#safety)) or a valid `.json` (`.template.json`, an object), or more than 20 MB;
- a file of `assets/` or `fonts/` that the upload of the library would refuse: extension other than png, jpg, jpeg,
  gif, svg, webp, ttf, otf, content that does not match the extension (image that cannot be read, font without
  TrueType / OpenType signature), more than 10 MB;
- a row whose `path` leaves the templates folder (`..`, absolute path);
- more than 10,000 files, or more than 512 MB once unzipped (bytes really extracted, not the sizes announced by the
  archive), or a `pdfmodel.json` bigger than 64 MB.

The files are extracted to a hidden temporary folder inside the templates folder, then swapped with the old ones
during the database transaction; on failure, the transaction is rolled back and the old files are put back. If some
old files cannot be put back, they are kept in a hidden folder `.backup-…` of the templates folder, named by the
error: copy them back by hand. Such an error (database, files) is logged and shown in the message after the import.

## Security

`lle_pdf_generator.path` must never be served by the web server (keep it outside `public/`, like the default
`data/pdfmodel`): it holds uploaded files, and a file placed in a served folder could be executed or downloaded.

## Database

The import keeps the ids of the archive, without resetting the sequences: it targets MySQL / MariaDB
(`AUTO_INCREMENT` follows the inserted ids). With PostgreSQL, reset the sequence of the table after an import
(`SELECT setval(…)`), otherwise the next template created fails.

### Foreign keys

The import runs `DELETE FROM` on the templates table, then inserts the rows of the archive. If an entity of the
project references the templates (foreign key to `lle_pdf_model`), the delete fails (the import is cancelled and
nothing changes) or cascades to the referencing rows, depending on the `ON DELETE` of the key. Do not use the import
in that case, or check the foreign keys first.

## Requirements

The `zip` PHP extension (suggested by the bundle). Without it, the export and import actions are hidden and their
routes answer with an error message.
