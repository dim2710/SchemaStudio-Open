# SS-026-008: рабочий реестр требований

Проверено 16.12.2026. Внешние требования отделены от внутренних инвариантов генератора. Звёздочки UI не определяют блокировку сохранения; текущие минимальные условия формирования узла не изменены. Условные требования должны иметь отдельные диагностические сообщения. Полный обзор Google, Яндекса, Bing и официально документированных ИИ-потребителей ещё предстоит; не считать эту таблицу исчерпывающей.

| Тип / свойство | Проверенное правило | Источник |
|---|---|---|
| BreadcrumbList / ListItem.name | обязательное имя пункта в общем случае; если item содержит Thing с name, Google допускает не дублировать name | https://developers.google.com/search/docs/appearance/structured-data/breadcrumb |
| BreadcrumbList / ListItem.item | обязательно для промежуточных пунктов, последнее можно не задавать | https://developers.google.com/search/docs/appearance/structured-data/breadcrumb ; https://yandex.ru/support/webmaster/en/supported-schemas/navigation-links |
| BreadcrumbList / ListItem.position | обязательная позиция; формируется автоматически | те же источники |
| WebSite / name, url | обязательны для функции названия сайта Google, на главной странице | https://developers.google.com/search/docs/appearance/site-names |
| LocalBusiness / name, address | обязательны для соответствующих результатов Google; address — составной объект | https://developers.google.com/search/docs/appearance/structured-data/local-business |
| Organization | у Google нет обязательных свойств; name/alternateName рекомендованы | https://developers.google.com/search/docs/appearance/structured-data/organization |
| FAQPage | Google прекратил вывод расширенных FAQ-результатов в мае 2026 года; тип Schema.org оставляем, не переносим требования QAPage на FAQPage | https://developers.google.com/search/updates |

Яндекс: документация организаций https://yandex.ru/support/webmaster/ru/supported-schemas/address-organization.html требует дополнительной проверки состава обязательных полей для конкретных сценариев отображения. Отдельно проверить поисковые функции для каталогов и применимость к OfferCatalog, ItemList. Для Service, WebPage и FAQPage не переносить внутренние минимальные требования в список обязательных внешних свойств без документального основания. Отсутствие звёздочки не означает, что генератор сформирует осмысленную сущность без данных. Полный перечень рекомендуемых полей ещё не реализован.
