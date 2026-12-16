# phprest — отчёт об исправлениях

- **config.php**: `route` объявлена как `function($app, $path)`, а вызывается с одним аргументом → `ArgumentCountError` на каждом запросе. `public/index.php`: относительный путь к конфигу, перехват `Throwable`.
- **Rest::cookie()**: читался заголовок `Cookies` (такого нет) и значения с `=` обрезались (base64 с `==` превращался в пустую строку). Теперь `Cookie`/`$_SERVER['HTTP_COOKIE']`, `explode('=', …, 2)`.
- **Rest::arguments()/Jsonb**: `$method->x ?? $model->x` всегда брал второй операнд (нет `__isset`) — исправлено в phproll.
- **Rest::__call()**: читалось свойство `$owner->{$name}->bindTo` вместо вызова метода; для неизвестных методов бросалось исключение «параметр не найден» вместо понятной ошибки.
- **Rest::model()**: в сообщение попадали `HTTP_HOST`/`REQUEST_URI`; `action` как строка (`'system'`) считалась вызываемой — теперь допускаются только `Closure`; `null` из модели давал пустой ответ.
- **Rest::run()**: исключения модели уходили клиенту как фатальная ошибка со стеком — теперь JSON `500` и запись в лог; `call_user_func_array` со строковыми ключами (именованные аргументы PHP 8).
- **Rest::params4rest()**: перезапись переменной цикла `$fields`, `bindTo` у строки-по-умолчанию (`'date'`).
- Ошибка подключения к БД с хостом/портом/пользователем больше не отдаётся клиенту (в лог).
- `Content-Encoding: utf-8` (невалидный заголовок) удалён.
- **View::php2js()**: данные встраивались в `<script>` без экранирования — сообщение с `` ` ``, `${…}` или `</script>` давало XSS. Теперь JSON → строковый литерал с HEX-экранированием.
- **View::xtemplate()**: `$vars = …` вместо `.=` (оставался только последний `tmpl-*`), неэкранированные `id`/`charset`; `View::partial()` вызывал несуществующий `Jsonb::str()`; `getPattern()` через `array_filter(explode())` терял сегмент `"0"` и пропускал `..`.
- **ACL**: `#[AllowDynamicProperties]` без `\`, `__sleep()`/`__debugInfo()` с неверными возвратами, обращение к `null` при отсутствии группы.
- `Application/view/index.phtml`: те же исправления, что в phproll.


## Раунд 3 (аудит dashboard-web)

- `Rest::response()` учитывает `code` из результата (раньше всегда HTTP 200, в т.ч. для ошибок и `crash()`).
- `Rest::run()`/`crash()` отдают `clientMessage()` вместо `getMessage()`.
- CORS: `corsHeaders()` из phproll; убрано сочетание `Allow-Origin: *` + `Allow-Credentials: true`.
