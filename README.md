<div align="center">

# Lean Redirects

**Переадресации для переезда и чистки сайта: «старый адрес → новый», маски, журнал 404. Один запрос к базе на страницу.**<br>
**Redirects for site migrations and cleanups: old URL → new URL, wildcards, 404 log. One indexed query per page.**

![WordPress 6.0+](https://img.shields.io/badge/WordPress-6.0%2B-21759b?logo=wordpress)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php)
![No dependencies](https://img.shields.io/badge/dependencies-none-green)
![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-lightgrey)

[Русский](#русский) · [English](#english)

</div>

---

## Русский

Лёгкая замена большим плагинам переадресаций. Меню **Инструменты → Переадресации** (права `manage_options`, меняются фильтром `lean_redirects_capability`).

### Что умеет

- Коды 301, 302, 307, 308 и 410 «удалено» (тема показывает свою страницу 404 с кодом 410).
- Старый адрес — путь от корня или полный адрес. Регистр и «/» по краям не важны (настраивается).
- Маски: `/old/*` → `/new/*`, «*» в новом адресе заменяется остатком пути. Длинные маски проверяются первыми.
- Параметры (`?utm_…`) переносятся на новый адрес (настраивается).
- Счётчик переходов и дата последнего у каждой переадресации. Можно выключить: это запись в базу на каждый переход.
- **Журнал 404:** адрес, сколько раз, когда, откуда пришли. Кнопка «Переадресовать» подставляет адрес в форму. Мусор (`.php`, `wp-login`, картинки, `.env`…) не пишется, список регулярных выражений задаётся в настройках. Старые записи удаляются раз в сутки (по умолчанию через 90 дней, не больше 5 000 адресов).
- Импорт CSV/TSV (`старый, новый[, код[, заметка]]`, разделитель определяется сам, заголовок пропускается) и экспорт в CSV.

### Как устроено

- Таблицы `{prefix}lean_redirects` (первичный ключ — старый адрес) и `{prefix}lean_redirects_404`.
- Проверка на `template_redirect` с приоритетом 1, раньше штатного `redirect_canonical`: один запрос по ключу, маски берутся из автозагружаемой опции. Админка, AJAX, REST, cron и не-GET запросы не затрагиваются.
- Хук `lean_redirects_changed` срабатывает после изменения масок или удаления: на него удобно повесить сброс кэша страниц.
- При удалении плагина таблицы и настройки удаляются, при отключении остаются.

### Установка

1. Скачайте zip из [Releases](https://github.com/zhekasystema/wp-lean-redirects/releases) и установите через «Плагины → Добавить новый → Загрузить», или скопируйте папку `lean-redirects` в `wp-content/plugins/`.
2. Активируйте плагин и откройте «Инструменты → Переадресации».

### Важно

- Переадресация работает, только если запрос доходит до WordPress. Статику (картинки, файлы), которую веб-сервер отдаёт сам, переадресуйте в nginx или `.htaccess`.
- При кэше страниц на сервере (nginx fastcgi/proxy cache) 301 тоже может кэшироваться. После правок сбросьте кэш.

### Лицензия

[GPL-2.0-or-later](LICENSE) © 2026 Евгений Федь

---

## English

A lightweight alternative to large redirect plugins. Menu: **Tools → Переадресации** (Redirects). The admin interface is in Russian.

### Features

- 301, 302, 307, 308 and 410 Gone.
- Source as a path or full URL; case and trailing slashes ignored (configurable).
- Wildcards: `/old/*` → `/new/*`; longer patterns win.
- Query strings (`?utm_…`) carried over (configurable).
- Hit counter and last hit date per redirect (can be turned off).
- **404 log** with count, dates and referrer; one click turns a 404 into a redirect. Junk requests are filtered by regex; old entries are pruned daily.
- CSV/TSV import and CSV export.

### How it works

Own tables `{prefix}lean_redirects` and `{prefix}lean_redirects_404`; a single primary-key lookup on `template_redirect` (priority 1), wildcards from an autoloaded option. Admin, AJAX, REST, cron and non-GET requests are skipped. Action `lean_redirects_changed` fires after changes, so you can purge your page cache. Uninstall removes tables and settings.

### Installation

Download the zip from [Releases](https://github.com/zhekasystema/wp-lean-redirects/releases) and upload it in Plugins → Add New, or copy the `lean-redirects` folder to `wp-content/plugins/`, then activate.

### License

[GPL-2.0-or-later](LICENSE) © 2026 Евгений Федь
