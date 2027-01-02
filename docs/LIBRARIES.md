# Libraries

Everything shopRex needs is part of it, unmodified, each library with its
license. Nothing is loaded from other servers, and there is no build step.

For browsers, in `assets/vendor/`:

| Library | Version | License | Source | Used for |
|---|---|---|---|---|
| `bootstrap` | 5.3.9 | MIT | <https://github.com/twbs/bootstrap> | storefront layout |
| `bootstrap-icons` | 1.13.2 | MIT | <https://github.com/twbs/icons> | storefront icons |
| `cropperjs` | 1.7.1 | MIT | <https://github.com/fengyuanchen/cropperjs> | cropping product images |
| `sortablejs` | 1.15.7 | MIT | <https://github.com/SortableJS/Sortable> | sorting menus and product images |
| `suneditor` | 3.4.3 | MIT | <https://github.com/JiHong88/SunEditor> | editor for pages and email templates |

For PHP, in `src/vendor/` (which browsers can't reach):

| Library | Version | License | Source | Used for |
|---|---|---|---|---|
| `phpmailer` | 7.5.3 | LGPL 2.1 | <https://github.com/PHPMailer/PHPMailer> | sending email |
| `tfpdf` | 1.34 | LGPL 2.1 | <https://github.com/Setasign/tFPDF> | PDF files |
| DejaVu Sans Condensed (in `tfpdf`) | 2.37 | [free](../src/vendor/tfpdf/font/unifont/DejaVu_LICENSE.txt) | <https://github.com/dejavu-fonts/dejavu-fonts> | font in PDF files |

## Updating one

They don't update themselves, so look at the sources from time to time,
PHPMailer's above all. Replace the files, change the version here and run the
tests.

- `phpmailer`: only `PHPMailer.php`, `SMTP.php`, `Exception.php` and `LICENSE`.
- `suneditor`: the three files from `dist/` of the npm package without
  `suneditor-contents.min.css`, plus `src/langs/de.js` and `fr.js` in `lang/`.
  `es.js`, `nl.js` and `pl.js` there were written for shopRex: keep them, and add
  keys a new version brings.
- `tfpdf`: `tfpdf.php` and `font/unifont/ttfonts.php`. The files
  `dejavusanscondensed*` are measurements tFPDF writes the first time it uses a
  font. They are included so that the shop never has to write into its program
  folder; `$ttffile` in them was changed to `__DIR__ . '/...ttf'`.
