# Catlyn demo

A [Catlyn](https://github.com/catlynmdm/catlyn) application with a demo computer store: 99 products in
13 categories, 44 variants and real product photos.

```bash
docker run -u "$(id -u):$(id -g)" --rm -v "$PWD":/var/www/html catlynmdm/php:8.5 \
    composer create-project --stability=beta catlyn/demo my-project
cd my-project
docker compose up -d
docker compose exec php vendor/bin/catlyn-install
```

Then open the workspace at <http://localhost/app> or the admin UI at <http://localhost/admin>.

Port 80 already in use? Start with `CATLYN_HTTP_PORT=8080 docker compose up -d` and open <http://localhost:8080> instead.

The demo also has one user per team, all with the password `Catlyn-Demo-2026!`, to show what each
role sees: `pm.mueller` (product manager), `content.schmidt` (marketing), `pricing.weber`
(pricing), `translator.dubois` (translations), `logistics.fischer` (logistics) and `sales.meier`
(sales, read only).

On Linux, if your user id is not 1000, run `export CATLYN_UID=$(id -u) CATLYN_GID=$(id -g)` before
`docker compose up`.

Brands, products, descriptions and EANs are fictional. The photos are public domain (CC0 or Public
Domain Mark), see [demo/data/CREDITS.md](demo/data/CREDITS.md). Run `app:demo:install` again to
reset the demo data.

This repository is generated from the [catlynmdm/catlyn](https://github.com/catlynmdm/catlyn)
monorepo. Do not send pull requests here: open them in the monorepo.

Licensed under the GNU General Public License v3.0 (GPLv3). See [LICENSE.md](LICENSE.md).
