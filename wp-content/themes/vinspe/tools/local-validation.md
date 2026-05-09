# Local validation

These helpers validate the Docker WordPress runtime with a reproducible local
dataset.

## Seed data

```powershell
docker compose run --rm wpcli wp eval-file /var/www/html/wp-content/themes/vinspe/tools/local-seed.php --allow-root
```

The seed is idempotent and creates:

- users: `vinspe_curator`, `vinspe_viewer`, `vinspe_editor`
- artists, directors, studios, genres and tags
- music videos with custom-table metadata, relationships, countries and embeds
- reviews, ratings, likes, follows, favorites, public/private lists and comments
- ad campaigns, creatives, impressions and clicks

All local seeded users use the password `VinspeLocal2026!`.

## Pretty permalinks

The HTTP smoke expects `/wp-json/mvp/v1/...` to route through WordPress REST.
Run this once after creating the Docker WordPress site:

```powershell
docker compose run --rm wpcli wp rewrite structure '/%postname%/' --allow-root
docker compose run --rm wpcli wp rewrite flush --hard --allow-root
```

## Internal smoke

```powershell
docker compose run --rm wpcli wp eval-file /var/www/html/wp-content/themes/vinspe/tools/local-smoke.php --allow-root
```

Checks schema, seeded data, CPT create/edit flow and REST contracts inside
WordPress.

## HTTP smoke

```powershell
powershell -ExecutionPolicy Bypass -File wp-content/themes/vinspe/tools/local-http-smoke.ps1
```

Checks admin pages, public pages and selected REST endpoints over HTTP.

## IMVDb API key

Do not commit the key. Configure it in one of these local-only ways:

```powershell
docker compose run --rm wpcli wp option update mvp_imvdb_api_key "YOUR_KEY_HERE" --allow-root
```

or expose it as an environment variable named `IMVDB_APP_KEY` or
`IMVDB_API_KEY`. The importer reads the WordPress option first, then falls back
to the environment.
