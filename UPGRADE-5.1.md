# Upgrade to 5.1 (history of the template files, security fixes)

### Database

New table `lle_pdf_model_version` (`Lle\PdfGeneratorBundle\Entity\PdfModelVersion`), with a unique index on
(`model_id`, `model_code`, `number`): generate the migration with `bin/console make:migration`.

### Disk space

The copies of the files (`.versions/` in the templates folder) are never purged: see
[Cleaning](docs/versions.md#cleaning).

### Existing templates

Create the first version of the templates uploaded before the history:

```bash
bin/console lle:pdf-generator:init-versions
```

### Roles

New role `ROLE_PDFMODEL_ACTION_RESTORE` (`PdfModelRoles::RESTORE`), to restore a previous file:
`bin/console lle:credential:warmup` registers it (CredentialBundle), then give it to the groups.

### Your own screen

With `screens.enabled: false`, add the "File history" tab to your screen: see
[History of the template files](docs/versions.md#show-page).

### Dependencies

`doctrine/doctrine-bundle` and `symfony/security-core` are now required (listener of the uploads, author of a
version).

### Security fixes

Changes of behavior from the security audit:

- **Generated PDFs are deleted from the temporary folder.** `PdfGenerator::generatePath()` and
  `PdfToPdfArchiveConverter::convertToZugferdPdf()` return a file that **the caller deletes** once used.
- **Images given by path stay in the project.** The images of the data (`${@img[...]}` of a `word_to_pdf` template,
  `image` parameter of a `crudit_report` data source) are read only if they are image files of the templates folder, of
  the project or of a folder of the new option `lle_pdf_generator.image_dirs` (relative to the project, or absolute).
  An image outside (`/mnt/uploads/…`) is refused: add its folder to `image_dirs`. URLs and stream wrappers are not
  read any more by `Pdf::drawImage()` (TCPDF) either. The path is resolved before the check (`realpath`): **with
  symbolic links** (Deployer, Capistrano: `data/…` or `public/uploads` linked to `shared/`), the folder of the
  templates is allowed as it is resolved, but the other shared folders are outside the project once resolved: list
  them in `image_dirs` (`public/uploads` is enough, its link is followed). A refused image is logged (warning, "image
  refused") and the document shows the name of the variable instead.
- **Import and export of the templates follow the rules of the upload** ([Copy the templates](docs/transfer.md)): the
  files of the templates must be `.docx` or `.json`, those of `assets/` and `fonts/` must be images and fonts accepted
  by the library (extension, content, 10 MB). The export leaves out the other files. An archive made by an older
  version that holds other files is refused: remove them from the archive.

- **Template files are checked when they are sent.** The `file` field of the admin screen and the import of an archive
  accept `.docx` (a valid Word document, 20 MB at most) and `.json`, nothing else. A `.docx` with an external
  reference (linked image or object, `INCLUDETEXT`/`INCLUDEPICTURE`/`LINK` field…) is refused, and so is a
  conversion of such a template already on the disk: remove the links from the document (insert the images). See
  [Word templates](docs/word-to-pdf.md#safety). **Check the existing templates before the update**: images copied
  from a browser into Word often leave a linked image or an `INCLUDEPICTURE` field, and such a template would be
  refused at its next generation. `bin/console lle:pdf-generator:check-templates` lists them (exit code 1 if any).
  The result of the inspection is kept for a file that does not change, so a batch inspects its template once.
- **The answer of unoserver is checked**: it must come in 60 s without data and 300 s in all, be at most 200 MB and
  start with `%PDF-`.
- Isolate the unoserver service (no shared volume, no internal network): see [Installation](docs/installation.md).

- **`PdfGenerator` is reset between two requests** of a long-running process (FrankenPHP worker, RoadRunner…): the
  options (`addOption()`) and criteria (`setCriteria()`) set during a request no longer apply to the next one. Set them
  at each request (or before each generation), not once at boot. Nothing changes with PHP-FPM. The reset is the one
  of `kernel.reset`: it also happens between two messages of a **Messenger worker**, and the values are emptied, not
  restored to their initial state, so an option or criterion set by `calls:` in the service configuration is lost
  at the first reset: set it in a listener (request, message) instead.
- **A value of a Word variable that is not a text** (array, object other than `\DateTime`) no longer stops the
  generation with a `TypeError`: the variable keeps its name like an unknown variable. A value found by the fallback
  of an unknown variable is escaped like the others.

- **The preview ("Show the PDF") renders the template of the screen**, found by its id: it used to look for the first
  template of the same code. The `code` is still not unique, on purpose: with `setCriteria()` (a template per tenant)
  several templates share a code. The form refuses a `code` of more than 50 characters and a `libelle` of more than
  255 (SQL error before).

- **`crudit` and `typst` run with a minimal environment**: only `PATH`, `HOME`, `LANG`/`LC_*`, `TZ`, `TMPDIR`, `XDG_*`
  and `TYPST_*` are passed on, not the secrets of the application (`DATABASE_URL`, `APP_SECRET`…). If your installation
  needs another variable for them, tell us. The data given to crudit is limited to 50 MB, the document to 200 MB.
- **Previews are limited** to 10 per user and per minute (HTTP 429 beyond), counted in `cache.app`:
  `lle_pdf_generator.preview_limit` (`0` to remove the limit).

- **Dependencies**: `ext-zip`, `ext-dom`, `ext-libxml`, `ext-json` and `ext-mbstring` are now required (the checks of
  the template files and the import need them). `laminas/laminas-escaper`, `laminas/laminas-stdlib` and
  `symfony/dotenv` are no longer required by the bundle (unused; PhpWord brings the Laminas packages itself): if your
  application uses them, require them yourself. The bundle conflicts with `2lenet/crudit-bundle` older than 1.24.2.

- **The history of a deleted template is deleted with it** (rows of `lle_pdf_model_version` and copies in `.versions/`).
  Histories of templates deleted before 5.1 stay on disk and in the table, and are no longer downloadable: delete them
  by hand if needed. The download of a version now requires its template to exist, like the restoration.
- **Return to the previous page** (import, restoration, designer) is checked on the scheme, host **and port**, without
  user info, by one shared class (`SameSiteUrl`): a `Referer` on another port is ignored.

- **Quality fixes**: the parameters of `PdfGenerator::generate*()` and `PdfIterable` accept any iterable (generator,
  collection), read once; a `null` line no longer ends a table early. `PdfArchive` (PDF/A) writes the key
  `/OutputCondition` (was misspelled), a valid date for the attached files and a random `/ID` per document.
  `Signature::getPassword()` and `getCertificate()` return `?string` (they used to fail with a `TypeError` when unset).
  The `crop` option of `Pdf::drawImage()` works again: it wrote in a folder that does not exist
  (`vendor/web/media/pdf`), it now uses a temporary file deleted after drawing.

### Configuration

New options `lle_pdf_generator.image_dirs` (default: none) and `lle_pdf_generator.preview_limit` (default: 10): see
[Configuration](docs/configuration.md).
