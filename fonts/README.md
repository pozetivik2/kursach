# Шрифты проекта

## fonts/ — для генерации PDF (вне веб-корня)

`DejaVuSans.ttf` — TrueType с кириллицей, встраивается в PDF (`src/pdf.php`).
Источник: DejaVu Fonts, лицензия — `LICENSE`.
Путь переопределяется в `config.php → pdf.font`. Формат OpenType/CFF (.otf) не поддерживается.

## public/assets/fonts/ — для интерфейса (ТЗ 5.2)

`Inter-Regular.ttf`, `Inter-Bold.ttf` — шрифт интерфейса Inter.
Источник: репозиторий rsms/inter, каталог `extras/ttf` в архиве релиза. Лицензия SIL OFL 1.1.

`MaterialSymbolsOutlined.ttf` — набор иконок Material Symbols Outlined.
Источник: репозиторий google/material-design-icons, каталог `variablefont`,
файл `MaterialSymbolsOutlined[FILL,GRAD,opsz,wght].ttf` — переименовать в `MaterialSymbolsOutlined.ttf`.
Лицензия Apache 2.0.

Все файлы хранятся в репозитории, поэтому запуск не требует установки шрифтов в систему
и обращения к внешним серверам.