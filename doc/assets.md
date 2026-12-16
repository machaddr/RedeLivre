# Artwork and third-party notices

Rede Livre retains the original mark in `public/assets/img/redelivre.png`. The default banner is `public/assets/img/coast.webp`, shared by the welcome page and profiles without a custom cover. The demo portraits are stored under `public/assets/img/portraits/`.

The original logo came with the project. The coastal illustration and the demo portraits were generated for the website. The portraits represent fictional accounts used by the local preview.

## Software and icons

- The [Credits page](../src/Views/pages/credits.php) at `/credits` lists the software used by this release. It reads the PHP package list from the Composer lockfile and the additional acknowledgements from [the credits catalogue](../config/credits.json). Keep font and icon licenses and bundled library notices with the project.
- [Silk icons by Mark James](https://github.com/legacy-icons/famfamfam-silk) are distributed under [CC BY 2.5](https://creativecommons.org/licenses/by/2.5/). See [the bundled notice](../public/assets/img/silk/LICENSE.md).
- [Source Sans 3](../public/assets/fonts/LICENSE) uses the SIL Open Font License. [Phosphor icons](../public/assets/icons/LICENSE) use MIT. Material Icons are from Google.
- [Highlight.js](../public/assets/highlight/11.13.0/LICENSE) runs in a browser worker. [PDF.js](../public/assets/pdfjs/6.5.438/LICENSE) handles client-side PDF rendering. Their pinned npm artifacts are served locally. Use `scripts/highlight.py` and `scripts/pdfjs.py` from the source distribution when refreshing vendor assets. Check the versions and integrity hashes first.
- The server's PHP dependencies, including the ZIP reader, are pinned in `composer.lock`. See the dependency licenses under `vendor/` after installing. Review third-party terms before redistributing a modified package.
