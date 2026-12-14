# History of the template files

Each file uploaded for a template is kept, with who uploaded it and when. A previous file can be downloaded, or
restored as the current file of the template.

## What is recorded

A version is recorded at each **upload** of the `file` field of a template (VichUploader `vich_uploader.post_upload`
event), whatever the screen or the code that uploads it, and at each restoration. The changes of the other fields,
the files saved by the [designer](crudit-designer.md) and the [import of an archive](transfer.md) are not recorded at
once: such a file is recorded when a version is restored over it (see [Restoration](#restoration)).

| Field of `PdfModelVersion` | |
|---|---|
| `modelId`, `modelCode` | Template: its id and its code (kept up to date when the code changes) |
| `number` | Version number, from 1 for each template |
| `originalName`, `size` | Name of the file on the computer of the author, size in bytes |
| `createdAt`, `createdBy` | Date, and identifier of the logged-in user (`getUserIdentifier()`); empty in a command |
| `restoredFrom` | Number of the restored version, for a restoration |
| `storedName` | Name of the copy in the versions folder |
| `hash` | SHA-256 of the content: tells which version is the current file of the template |

The versions are stored in the `lle_pdf_model_version` table, without a foreign key to the templates table: the
[import of an archive](transfer.md) empties and refills that table with the ids of the source platform, which a
foreign key would block. The versions of a template are those of its id **and** its code: after an import, a template
that has the id of another template of this platform does not show its history. When the code of a template changes,
its versions follow it, unless its id already has versions under the new code (history of another template, before an
import): the two histories are not mixed, the old one stays under the old code and a warning is logged. The history of
a template deleted in the application is deleted with its versions and their copies in `.versions/` (otherwise they
would stay downloadable and use disk space). A template removed by the import of an archive keeps its history, which
is not downloadable (the download needs the template to exist). The history is deleted right after the flush of the
deletion: if a transaction of your own is rolled back after that, the template comes back without its history.

A unique index on (`model_id`, `model_code`, `number`) prevents two versions with the same number: when two uploads
of the same template save their version at the same time, the second one takes the next number (up to 3 attempts).
In a restoration, which saves in a transaction, there is no other attempt: the restoration fails and can be done again.

The files are copied in the hidden folder `.versions/` of the templates folder (`lle_pdf_generator.path`). The export
of the templates skips hidden elements and the import does not touch them: the history stays on its platform. Back up
this folder with the templates folder.

A version is saved after the flush of the template (`postFlush`), by a direct insertion (DBAL), not by a second flush.
If this insertion fails, the error is logged and the file is uploaded without its version: Vich has already deleted
the previous file, so cancelling the upload would leave the template pointing to a deleted file. Such a file is
recorded when a version is restored over it.

## Show page

The [admin screen](admin-screen.md) of the bundle has a "File history" tab: versions, the latest first, with "Download"
and "Restore" actions. The badge marks the version whose content is the current file of the template (the latest one
with this content); no version has it when the current file was saved by the designer or brought by an import.

With your own screen, add the tab to its `getTabs()` (translation key `tab.pdfmodel_versions`, in the domain of your
screen):

```php
use Lle\PdfGeneratorBundle\Crudit\PdfModelVersionTab;

public function getTabs(): array
{
    return [PdfModelVersionTab::LABEL => PdfModelVersionTab::new()];
}
```

Without Crudit, render the history in a template:

```twig
{{ render(controller('Lle\\PdfGeneratorBundle\\Controller\\PdfModelVersionController::history', {resource: model})) }}
```

## Routes and roles

| Route | Role | |
|---|---|---|
| `lle_pdf_generator_version_download` (GET `/pdfmodel/version/{id}`) | `ROLE_PDFMODEL_SHOW` | File of the version, under its original name |
| `lle_pdf_generator_version_restore` (POST `/pdfmodel/version/{id}/restore`) | `ROLE_PDFMODEL_ACTION_RESTORE` | Restores the version (CSRF token `_token`, id `PdfModelVersionController::CSRF_TOKEN_ID`), then redirects to the referer with a message |

With [CredentialBundle](https://github.com/2lenet/CredentialBundle), `bin/console lle:credential:warmup` registers
`ROLE_PDFMODEL_ACTION_RESTORE` (`PdfModelRoles::RESTORE`) in the `PDFMODEL` section (`PdfModelCredentialWarmup`).

## Restoration

A restoration:

1. records the current file of the template first, if no version has its content (file saved by the designer, brought
   by an import, or uploaded before the history): date of the file, author unknown;
2. copies the version as a new file of the templates folder;
3. saves the template and a new version (`restoredFrom`) in one transaction;
4. deletes the previous current file, which now always has a copy in `.versions/`.

If saving fails (database error), nothing is saved: the template keeps its file, the copies made in steps 1 and 2 are
removed and an error message is shown.

## Existing templates

The templates uploaded before the history have no version. Create their first version (date: `updatedAt` of the
template, author unknown):

```bash
bin/console lle:pdf-generator:init-versions
```

Only the templates with a single file of the templates folder and no version are concerned: the command can be run
again.

## Cleaning

Nothing is purged: the copies of `.versions/` accumulate, those of the deleted templates included, and a restored
version shares the copy of the version it restores. To free space, delete the rows of `lle_pdf_model_version` you no
longer need, then the files of `.versions/` that no row references (`stored_name`).
