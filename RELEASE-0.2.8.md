# SchemaStudio 0.2.8-pl — release candidate / кандидат

## English

This candidate expands the block catalog, multiple independent ItemLists, page types, global Person, service price and optional tariff modes, Review/AggregateRating, and supported Gallery/MIGX selections. The manager supports Russian and English, revision-aware writes and read-only previews. Existing legacy configurations remain supported; no automatic migration is required. Fresh installations keep public output disabled.

For configured Gallery/MIGX selections, the administrator must match the source, sorting and pagination to the visible page. Gallery support is deliberately limited to the tested Gallery 2.0.5-pl local root filesystem configuration; unsupported media, ACL or context differences fail closed. No general renderer introspection, arbitrary custom filtering, remote CDN or guarantee of rich search results is claimed.

Targeted native source-level testing passed on MODX 2.8.10-pl and 3.2.5-pl, including stored configurations, manual public output, cache, Gallery/Review and read-only manager preview parity. The final transport installation/upgrade matrix, automatic HTTP output and release security/signing checks remain required. Native Windows installation is not established.

Thanks to [Alexander Palochkin (rumata-estor)](https://github.com/rumata-estor) ([ModStore author profile](https://modstore.pro/authors/rumataestor)) for testing, feedback and the mixed resource-selection optimization ([PR #2](https://github.com/dim2710/SchemaStudio-Open/pull/2), PERF-01).

## Русский

Кандидат расширяет каталог блоков, поддерживает независимые ItemList, дополнительные типы страниц, глобальный Person, режимы стоимости и необязательные тарифы, Review/AggregateRating и поддерживаемые источники Gallery/MIGX. Интерфейс RU/EN, сохранение с ревизиями и предпросмотр без записи. Прежние конфигурации поддерживаются без автоматической миграции. При чистой установке публичный вывод отключён.

Для настроенных Gallery/MIGX администратор обязан сопоставить источник, порядок и ограничение с видимой страницей. Gallery ограничена проверенной версией 2.0.5-pl и стандартным локальным корневым источником файлов; неподдерживаемые параметры, ACL или различающиеся контексты приводят к безопасному пропуску данных. Не обещаются анализ произвольного вывода, пользовательские фильтры, внешние CDN или расширенная поисковая выдача.

Целевые нативные испытания исходников прошли на MODX 2.8.10-pl и 3.2.5-pl: сохранение, ручной публичный вывод, кэш, Gallery/Review, соответствие read-only предпросмотра. Приёмка точного транспортного пакета, автоматический публичный вывод, проверки безопасности и подпись остаются обязательными. Нативная установка Windows не подтверждена.

Благодарим [Александра Палочкина (rumata-estor)](https://github.com/rumata-estor) ([профиль автора ModStore](https://modstore.pro/authors/rumataestor)) за тестирование, обратную связь и оптимизацию смешанной выборки ресурсов ([PR #2](https://github.com/dim2710/SchemaStudio-Open/pull/2), PERF-01).
