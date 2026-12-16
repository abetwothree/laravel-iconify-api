@verbatim
# Laravel Iconify API

This app renders Iconify icons with `abetwothree/laravel-iconify-api`. Icon names are `prefix:name`, and every
prefix needs its icon set installed on the server. Use the package manager the app already uses for icon sets; with
none yet, use Composer: `composer require iconify-set/{prefix}`. Keep sets out of `require-dev` and `devDependencies`.

- In Blade, render an icon as inline SVG with the `<x-icon>` component. It needs no JavaScript. A Composer set
  ships an enum of its icon names, such as `IconifySet\Heroicons`, so a misspelled icon is a PHP error.

<code-snippet name="Render an Iconify icon in Blade" lang="blade">
@use('IconifySet\Heroicons')

<x-icon name="heroicons:clock" class="size-4" />
<x-icon :name="Heroicons::Clock" class="size-4" />
</code-snippet>

- In Vue, React or web components, use Iconify's own component, and keep `@iconify` before `@vite` in the root
  Blade layout, so icons load from this app's `/iconify/api` instead of `api.iconify.design`.
- Before adding or debugging icons, read the `rendering-iconify-icons` skill. It covers installing sets, blank
  icons, the "Could not find the icons file for the set" error, icon options, CSP nonces, the app's own icon sets,
  production deploys and upgrading from 1.x.
@endverbatim
