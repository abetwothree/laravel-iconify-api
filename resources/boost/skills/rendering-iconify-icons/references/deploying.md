# Production deploys

The package reads icon set files at runtime, not only while assets build. The cache does not replace the files:
an icon nobody has requested since the cache was last emptied still reads its set file. If no source holds a set
on the server, every page with an `<x-icon>` or `icon()` for it returns 500, and the API answers 404 for that set.

Pick the setup by where the app installs its sets.

## Composer sets

Sets installed with `composer require iconify-set/{prefix}` sit in `vendor/` and live in Composer's `require`.
`composer install --no-dev` installs them, so a deploy or Docker image that runs it needs nothing else. Make sure
none of them is in `require-dev`.

This is also the smallest fix when a deploy drops `node_modules`. To move an app from npm sets to Composer sets:

```bash
composer require iconify-set/heroicons iconify-set/mdi
npm uninstall @iconify-json/heroicons @iconify-json/mdi
```

- List every prefix the app uses, including prefixes used only by JS components.
- Keep `@iconify/vue`, `@iconify/react` and the other component packages in npm. They are browser code, not
  icon data.
- No config change is needed: the default `sources` include `composer-icon-sets`. Check a published
  `config/iconify-api.php` for a `sources` list that leaves it out.
- No `cache:clear` is needed. The cache token follows the source, so the moved sets read fresh entries.

A Docker final stage that runs `composer install --no-dev` then has the sets, and needs nothing copied from the
node stage except `public/build`.

## npm sets

Keep the sets in `dependencies`. Build, prune the dev packages, and deploy what is left:

```bash
npm ci
npm run build
npm prune --omit=dev
```

In a Docker multi-stage build, end the assets stage with the prune and copy `node_modules` into the final stage:

```dockerfile
FROM node:26-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build && npm prune --omit=dev

FROM php:8.5-fpm-alpine
WORKDIR /var/www/html
# ...
COPY --from=assets /app/public/build ./public/build
COPY --from=assets /app/node_modules ./node_modules
```

To ship only the icon data, copy `/app/node_modules/@iconify-json` to `./node_modules/@iconify-json` instead. Add
`node_modules` to `.dockerignore`, or `COPY . .` copies the local `node_modules` over the one `npm ci` built.

## Committed JSON

To ship sets with neither Composer set packages nor npm in production, copy each set's folder into a committed
directory and add a `path` source for it:

```text
resources/icons/heroicons/    copied from node_modules/@iconify-json/heroicons (icons.json, info.json)
resources/icons/mdi/
```

```php
'sources' => [
    ['source' => 'path', 'path' => resource_path('icons')],
    ['source' => 'npm-icon-sets', 'path' => base_path('node_modules')],
    ['source' => 'npm-collection', 'path' => base_path('node_modules')],
    ['source' => 'composer-icon-sets'],
    ['source' => 'composer-collection'],
],
```

The copy is refreshed by hand when a set updates. A refreshed copy needs no `cache:clear`, because the `path`
token follows the files' modification times.

Do not use `icons_location` for this. It is a deprecated 1.x key that raises a deprecation notice at boot and is
removed in 3.0.

## Zero-downtime deploys

A deploy into a new release folder with a shared cache needs no icon step. The package caches no file paths, and
the cache keys of npm and Composer sets follow the installed version, not the folder. A `path` source's token
includes its folder, so each release starts its own entries for those sets, and the old ones age out after
`found_cache_ttl`.

## After the deploy

```bash
php artisan about --only=iconify
curl -s "https://example.com/iconify/api/collections"
```

The first lists each source and how many sets it holds; a source that should hold sets but shows 0 is the
problem. The second lists every set the app can serve.
