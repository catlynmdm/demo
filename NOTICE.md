# Notice

Catlyn is a modified version ("fork") of the following software, used under the terms of the GNU General Public License version 3:

| Catlyn package | Based on | Upstream version |
| --- | --- | --- |
| `catlyn/catlyn` | `pimcore/pimcore` | 11.5.14.1 |
| `catlyn/admin-ui-classic-bundle` | `pimcore/admin-ui-classic-bundle` | 1.7.16 |
| `catlyn/quill-bundle` | `pimcore/quill-bundle` | 1.0.3 |
| application skeleton | `pimcore/skeleton` | 2024.4.2 |

The upstream software is licensed GPLv3 / Pimcore Commercial License (PCL). Catlyn is distributed **only under GPLv3**; the commercial license does not apply to Catlyn. Copyright and trademark notices of the original work are in [LICENSE.md](LICENSE.md).

The per-file source headers were consolidated into a Catlyn GPLv3 header that refers to this file and LICENSE.md. This notice and the license files are distributed with the source code.

## Modifications

Made by the Catlyn contributors, 2026-12-05:

- Renamed the product throughout: PHP namespaces (`Pimcore\` → `Catlyn\`), Composer package names, bundle names, configuration keys, service IDs, routes, Twig functions, environment variables and constants, CLI commands, database identifiers, JavaScript namespaces, CSS classes, translation keys, and file and directory names.
- Replaced the Pimcore logos, brand icons, login illustrations and colour scheme with the Catlyn brand (see `branding/`).
- Removed the admin UI's automatic update check and usage-statistics upload to `liveupdate.pimcore.org`.
- Version numbering restarted at Catlyn 1.0.0.
- Added a self-built PHP runtime Docker image (`.docker/php/Dockerfile`).
- Replaced the dual-license (GPLv3 / PCL) source file headers with a GPLv3-only Catlyn header; original copyright is recorded in this file.

## Third-party code included in Catlyn source files

- `packages/catlyn/lib/Tool/DomCrawler.php` contains HTML parsing code adapted from `symfony/dom-crawler` 6.4, Copyright (c) Fabien Potencier, licensed under the MIT License (https://github.com/symfony/symfony/blob/7.4/LICENSE).
