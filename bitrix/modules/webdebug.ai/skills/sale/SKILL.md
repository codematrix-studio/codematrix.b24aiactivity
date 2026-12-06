---
name: sale
title: Интернет-магазин
description: Работа с интернет-магазином Битрикса: заказы, корзина, оплаты, доставки, скидки, свойства, статусы, покупатели, чеки и настройки. Когда вопрос касается модуля sale или оформления заказа.
group: Магазин
---

# Интернет-магазин

Модуль `sale` проводит покупку от корзины до оформленного заказа. Он связывает
товары с покупателем, оплатой, доставкой, скидками, статусами и документами.

Товары, цены, остатки, НДС и торговые предложения хранит модуль `catalog`.
`sale` получает эти данные при добавлении позиции в корзину и расчёте заказа.
Не путайте зоны ответственности: настройка каталога — `catalog-setup`, цены и
остатки — `price-stock-update`, публичный шаблон магазина — `shop-template`.
Этот навык — точка входа для вопросов о самом магазине и модуле `sale`.

Для работы подключите модули:

```php
if (!\Bitrix\Main\Loader::includeModule('sale')) {
    throw new \RuntimeException('sale module is unavailable');
}

if (!\Bitrix\Main\Loader::includeModule('catalog')) {
    throw new \RuntimeException('catalog module is unavailable');
}
```

## Когда применять

- Вопрос касается заказа, корзины, оплаты, доставки, статуса или свойств заказа.
- Нужно создать, изменить, отменить или удалить заказ.
- Нужно разобраться со скидками, купонами, чеками, счётом покупателя или правами.
- Нужно прочитать заказы, оплаты или отгрузки для отчёта, интеграции или экспорта.
- Нужно настроить типы плательщиков, свойства, статусы, платёжные системы или
  службы доставки.
- Нужно понять, почему корзина, оплата или отгрузка ведут себя не так.

## Границы `sale` и `catalog`

```text
Товар или торговое предложение -> Корзина -> Заказ
                                      sale
```

- `catalog` хранит товар, торговое предложение, цену, остаток, НДС и единицу
  измерения.
- `sale` хранит корзину, заказ, оплаты, отгрузки, свойства заказа, скидки
  корзины, статусы и историю.
- Если у товара есть торговые предложения, в корзину добавляют конкретное
  предложение, а не родительскую карточку.
- `PRODUCT_ID` позиции корзины должен существовать в `Bitrix\Catalog\ProductTable`.
  ID элемента инфоблока сам по себе недостаточен.

Резервирование и списание связывают обе подсистемы: заказ и отгрузка относятся к
`sale`, а остатки и складской учёт — к `catalog`.

## Слои API

| Слой | Основные классы | Для чего |
| --- | --- | --- |
| Объектная модель | `Bitrix\Sale\Order`, `Basket`, `Payment`, `Shipment`, `PropertyValue` | Создание и изменение заказа с проверками, пересчётами и событиями |
| ORM | `Bitrix\Sale\Internals\*Table` | Списки, фильтры, отчёты, агрегаты, чтение данных |
| Менеджеры и сервисы | `PaySystem\Manager`, `Delivery\Services\Manager`, `Cashbox\Manager`, `DiscountCouponsManager` | Выбор настроенного сервиса с учётом ограничений |
| Классический API | `CSaleOrder`, `CSaleBasket`, `CSaleUserAccount` | Проверки прав и операции без полной замены в D7 |

Правила выбора:

- Меняйте заказ и его части только через объектную модель.
- ORM используйте для чтения заказов, корзины, оплат, отгрузок и отчётов.
- Настройки и справочники можно создавать через профильные ORM-классы, если это
  предусмотрено их контрактом.
- Сервис выбирайте через менеджер с ограничениями, а не по ID из запроса.
- Классический API применяйте точечно: проверка прав, профили, счёт покупателя,
  налоги, обмен.
- Не меняйте один заказ одновременно через объектную модель и `CSaleOrder` или
  ORM: объект станет устаревшим.

## Модель заказа

```text
Order
├─ BasketItem
├─ Payment -> PayableItem
├─ Shipment -> ShipmentItem -> BasketItem
├─ PropertyValue
└─ Discount / Coupons
```

`Order` объединяет сайт, покупателя, тип плательщика, валюту, сумму, статус и
коллекции. Коллекции загружаются лениво:

- `getBasket()` — `Bitrix\Sale\Basket`;
- `getPropertyCollection()` — `Bitrix\Sale\PropertyValueCollection`;
- `getPaymentCollection()` — `Bitrix\Sale\PaymentCollection`;
- `getShipmentCollection()` — `Bitrix\Sale\ShipmentCollection`;
- `getDiscount()` — `Bitrix\Sale\Discount`.

Состояние заказа хранится в полях `PAYED`, `DEDUCTED`, `ALLOW_DELIVERY`,
`CANCELED`, `MARKED` и `STATUS_ID`. Не подменяйте эти поля статусом: статус
заказа и состояние оплаты или отгрузки — разные вещи.

## Жизненный цикл заказа

Базовый серверный сценарий:

1. Загрузить или создать корзину и пересчитать её.
2. Получить `getOrderableItems()` и проверить, что корзина не пуста.
3. Создать `Order::create($siteId, $userId, $currency)`.
4. Задать `setPersonTypeId()` до заполнения свойств.
5. Передать корзину через `setBasket()`.
6. Заполнить свойства заказа.
7. Создать отгрузку и выбрать доступную службу доставки.
8. Создать оплату и выбрать доступную платёжную систему.
9. Выполнить `doFinalAction(true)` и обновить сумму оплаты.
10. Сохранить заказ через `save()` и проверить результат.

`doFinalAction(true)` запускает накопленные действия, пересчитывает скидки,
налоги и итоговые поля. Не вызывайте его после каждого `setField()`: сначала
подготовьте изменения, затем пересчитайте и сохраните заказ один раз.

## Корзина

`Bitrix\Sale\Fuser` связывает корзину с посетителем. Различайте:

- `USER_ID` — учётная запись;
- `FUSER_ID` — владелец корзины, у гостя пользователя может не быть;
- `ORDER_ID` — пусто у текущей корзины, заполнено у корзины заказа.

Текущая корзина:

```php
$fuserId = \Bitrix\Sale\Fuser::getId();
$basket = \Bitrix\Sale\Basket::loadItemsForFUser($fuserId, $siteId);
```

Корзина заказа загружается только через `Order::load($id)->getBasket()`.
`Basket::loadItemsForFUser()` для неё не применяется.

Добавление товара:

```php
$result = \Bitrix\Catalog\Product\Basket::addProductToBasket(
    $basket,
    ['PRODUCT_ID' => $offerId, 'QUANTITY' => 1],
    ['SITE_ID' => $siteId]
);

$item = $result->getData()['BASKET_ITEM'];
$basket->save();
```

- `addProductToBasket()` подставляет провайдера, цену, НДС и доступность.
- При ручном `createItem()` обязателен `PRODUCT_PROVIDER_CLASS`.
- Для торгового предложения передавайте ID предложения.
- `Basket::refresh()` нужен после изменения товара или количества;
  `refreshData()` устарел.
- Цена, валюта и НДС товара каталога рассчитываются провайдером. Свою цену
  задавайте через `CUSTOM_PRICE`.
- Свойства позиции хранятся в `BasketPropertiesCollection`.
- `Basket::save()` допустим только для корзины без заказа. Для заказа
  сохраняйте `Order::save()`.
- `BasketTable` используйте для чтения, а не для изменения корзины.

## Создание и изменение заказа

Создание:

```php
$order = \Bitrix\Sale\Order::create($siteId, $userId);
$order->setPersonTypeId($personTypeId);
$order->setBasket($basket->getOrderableItems());
```

- `setBasket()` и `appendBasket()` допустимы только для нового заказа.
- Тип плательщика задаётся до получения коллекции свойств.
- Отгрузка создаётся через `getShipmentCollection()->createItem()`.
- Оплата создаётся через `getPaymentCollection()->createItem()`.
- Системная отгрузка хранит нераспределённые позиции; службу ей не назначают.
- Если оплата или отгрузка не нужны, их можно не создавать.

Изменение:

```php
$order = \Bitrix\Sale\Order::load($orderId);

if ($order === null) {
    throw new \RuntimeException('Order not found');
}

$order->setField('COMMENTS', 'Комментарий менеджера');
$result = $order->save();
```

- `Order::load()` загружает только заказ; коллекции — по обращению.
- Перед изменением проверьте актуальное состояние и права.
- Для параллельной работы используйте `Order::lock()`/`unlock()` и повторную
  загрузку. Блокировка не заменяет проверку состояния.
- Смена статуса — `setField('STATUS_ID', ...)` после проверки прав.
- Обычная отмена — `setField('CANCELED', 'Y')` и `REASON_CANCELED`, не удаление.
- Оплаченную оплату и отгруженную отгрузку нельзя удалить обычным `delete()`.
- При уменьшении количества сначала согласуйте позиции отгрузок, затем корзину.
- `PERSON_TYPE_ID` сохранённого заказа не меняйте как обычное поле: значения
  свойств старого типа не переносятся автоматически.
- `XML_ID` подходит как внешний ключ операции, но его индекс не уникален.
  Для защиты от дублей нужен собственный реестр или блокировка.

Сохранение возвращает `Bitrix\Sale\Result`. Проверяйте не только
`isSuccess()`, но и `getWarningMessages()`: ошибки дочерних сущностей могут быть
предупреждениями, а не ошибкой. После сохранения при необходимости перезагрузите
заказ и сверьте состояние.

## Свойства заказа

Настройка свойства — `Bitrix\Sale\Internals\OrderPropsTable`. Значение в
заказе — `Bitrix\Sale\PropertyValue`, сохранённая запись —
`OrderPropsValueTable`.

- Свойства привязаны к типу плательщика.
- Значение ищется по коду: `getItemByOrderPropertyCode('FIO')`.
- Тип `ENUM` принимает `VALUE` варианта, а не ID или название.
- Множественное свойство принимает массив.
- Файл, адрес и местоположение имеют собственные структуры значений.
- Местоположение задаётся строковым кодом, а не названием или числовым ID.
- `PropertyValueCollection::setValuesFromPost()` принимает данные формы.
- Сохраняйте значения только через `Order::save()`.
- `OrderPropsValueTable` — слой чтения для отчётов и интеграций.

Свойства заказа не равны свойствам товара и профилю покупателя. Профиль хранит
шаблон данных, заказ — собственную копию значений на момент оформления.

## Оплаты

Оплата — часть заказа. Создавайте её через коллекцию:

```php
$payment = $order->getPaymentCollection()->createItem();
$payment->setField('SUM', $order->getPrice());
$payment->setPaySystemService($paySystemService);
```

- Платёжную систему выбирайте через
  `PaySystem\Manager::getListWithRestrictions()` или
  `getListWithRestrictionsByOrder()`.
- `getObjectById()` возвращает сервис, но не подтверждает его доступность
  для конкретного заказа.
- `Payment::setPaid('Y')` запускает зачисление, отложенные события и постановку
  чека в очередь.
- Ручная оплата допустима, если платёжную систему не должен обрабатывать
  внешний сервис.
- Сумму оплаченной оплаты менять нельзя.
- Несколько оплат создаются несколькими `createItem()`.
- Неоплаченную оплату можно удалить; оплаченную — только через возврат.
- `setReturn()` выполняет финансовую операцию возврата, а не просто меняет флаг.
- Внутренний счёт — `PaymentCollection::createInnerPayment()` и
  `PaySystem\Manager::getInnerPaySystemId()`.
- Запуск оплаты — `PaySystem\Service::initiatePay()`.
- Ответ платёжной системы обрабатывает `Service::processRequest()`; штатная
  точка входа — `/bitrix/tools/sale_ps_result.php`.
- Свою платёжную систему размещайте в
  `/local/php_interface/include/sale_payment/<handler>/`.
- Платёжная система должна поддерживать `IRefund`/`IRefundExtended`, иначе
  возврат невозможен.

## Отгрузки и доставка

Отгрузка создаётся через `getShipmentCollection()->createItem()`. Позиции
добавляются из корзины:

```php
$shipment = $order->getShipmentCollection()->createItem();
$item = $shipment->getShipmentItemCollection()->createItem($basketItem);
$item->setQuantity($quantity);
$order->getShipmentCollection()->calculateDelivery();
```

- Службу доставки выбирайте через `Delivery\Services\Manager` с учётом
  ограничений и местоположения.
- `ShipmentCollection::calculateDelivery()` обновляет стоимость доставки.
- Системная отгрузка нужна для нераспределённых позиций.
- Частичная отгрузка: уменьшите количество исходной позиции и создайте вторую
  отгрузку на остаток.
- `allowDelivery()` разрешает доставку и меняет статус отгрузки по настройке.
- `DEDUCTED = 'Y'` списывает товар и запускает события и чеки.
- `tryReserve()`, `tryUnreserve()`, `tryShip()` работают с каталогом.
- Трек-номер хранится в `TRACKING_NUMBER`; трекинг настраивается классом
  службы доставки.
- Дополнительные услуги задаются через `setExtraServices()`.
- Транспортные заявки создаются через `Delivery\Requests\Manager` и не
  заменяют отгрузку.
- Собственная служба доставки — наследник `Delivery\Services\Base` с
  `calculateConcrete()` и регистрацией через
  `onSaleDeliveryHandlersClassNamesBuildList`.

## Резервирование и списание

Резерв хранится в `Bitrix\Sale\ReserveQuantity` и в полях
`RESERVED_QUANTITY` позиций отгрузки. Объектная модель синхронизирует их с
остатками каталога.

- Условие резервирования задаёт `Configuration::getProductReservationCondition()`:
  при создании, оплате, полной оплате, разрешении доставки или отгрузке.
- `Shipment::tryReserve()`, `tryUnreserve()`, `tryShip()`, `deliver()`.
- `Shipment::isReserved()` требует полного совпадения зарезервированного и
  требуемого количества.
- Смена склада у резерва с положительным количеством запрещена: сначала склад,
  затем количество.
- После `DEDUCTED = 'Y'` состав отгрузки менять нельзя.
- Доступное количество — `Reservation\BasketReservationService`.
- Прямая запись `RESERVED`, `RESERVE_QUANTITY` и `RESERVED_QUANTITY` обходит
  провайдер, историю и пересчёт остатков. Так делать нельзя.

## Скидки и купоны

Скидки каталога и правила корзины — разные механизмы:

- каталог — `CCatalogDiscount`, `Bitrix\Catalog\DiscountCouponTable`;
- магазин — `CSaleDiscount`, `Bitrix\Sale\Discount`,
  `DiscountCouponsManager`.

Опция `sale/use_sale_discount_only` определяет, участвуют ли скидки каталога.

- Правило создаётся и обновляется через `CSaleDiscount::Add/Update()`.
- Удаление — `Internals\DiscountTable::delete()`.
- Порядок расчёта: `PRIORITY` по убыванию, затем `SORT` по возрастанию.
- `LAST_LEVEL_DISCOUNT` останавливает текущий уровень, `LAST_DISCOUNT` —
  весь расчёт.
- Для корзины без заказа используйте
  `Discount::buildFromBasket()` и `Basket::applyDiscount()`.
- Для заказа — `Order::doFinalAction(true)`.
- Результат читайте через `getApplyResult()`.
- Купоны: `DiscountCouponsManager::init()`, `add()`, `get()`.
- Режимы купонов: `MODE_CLIENT`, `MODE_MANAGER`, `MODE_ORDER`, `MODE_SYSTEM`,
  `MODE_EXTERNAL`.
- `add() === true` означает только приём кода, а не применение скидки.
- Признак применения — `STATUS_APPLYED`.

## Статусы и события

- Заказ: `Bitrix\Sale\OrderStatus`, `Internals\StatusTable` с `TYPE = 'O'`.
- Отгрузка: `Bitrix\Sale\DeliveryStatus`, `TYPE = 'D'`.
- Названия статусов — `StatusLangTable`.
- Начальный и финальный статус — `getInitialStatus()` и `getFinalStatus()`.
- Допустимые переходы — `getAllowedUserStatuses()`.
- Разрешение оплаты по статусу — `OrderStatus::isAllowPay()` и опция
  `sale/allow_pay_status`.
- История изменений — `OrderHistory`; чтение — `CSaleOrderChange::GetList()`.

Ключевые события:

- `OnSaleOrderBeforeSaved` — можно изменить заказ или остановить сохранение;
- `OnSaleOrderSaved` — заказ уже сохранён;
- `OnSaleStatusOrderChange`, `OnSaleOrderPaid`, `OnSaleOrderCanceled`;
- `OnSaleShipmentDelivery`, `OnShipmentDeducted`, `OnShipmentAllowDelivery`;
- события полей и сущностей `OnSale*SetField`, `OnSale*EntitySaved`.

Не вызывайте `Order::save()` из `OnSaleOrderSaved` и `OnSale*EntitySaved`:
получите рекурсию. Для изменений используйте `OnSaleOrderBeforeSaved`, для
пост-обработки — идемпотентную очередь.

## Настройки магазина

Минимальный набор для оформления заказа:

- сайт магазина и валюта;
- тип плательщика и его привязка к сайту;
- группа и свойства заказа;
- статусы заказа и отгрузки;
- платёжные системы;
- службы доставки;
- компании, если используются;
- местоположения и налоги.

Тип плательщика:

- `PersonTypeTable` — запись типа;
- `PersonTypeSiteTable` — привязка к сайту;
- без привязки к сайту `PersonType::load($siteId)` тип не вернёт.

Свойства:

- `OrderPropsGroupTable` — группы;
- `OrderPropsTable` — настройки;
- `OrderPropsVariantTable` — варианты `ENUM`;
- `OrderPropsRelationTable` — связи с оплатой и доставкой.

Не создавайте настройки магазина в рантайме оформления заказа. Подготовьте их
заранее: код использует IDs и коды существующих настроек.

## Покупатели и внутренний счёт

- Заказы покупателя — `OrderTable` с фильтром `=USER_ID`; архив отдельно.
- Профили — `UserPropsTable`, `UserPropsValueTable`.
- Сохранение профиля — `CSaleOrderUserProps::DoSaveUserProfile()`.
- Удаление профиля — `CSaleOrderUserProps::Delete()`.
- Статистика — `BuyerStatistic`; список покупателей строится по ней.
- Внутренний счёт — `CSaleUserAccount`.
- `UpdateAccount()` принимает дельту, а не итоговый баланс.
- История операций — `UserTransactTable`.

## Права

Уровни доступа: `D` — закрыто, `P` — по компании, `U` — обработка заказов,
`W` — полный доступ.

Для конкретного заказа используйте классические проверки:

- `CSaleOrder::CanUserViewOrder()`;
- `CanUserUpdateOrder()`;
- `CanUserCancelOrder()`;
- `CanUserMarkOrder()`;
- `CanUserChangeOrderStatus()`;
- `CanUserChangeOrderFlag()`.

Матрица переходов статусов проверяется через `getAllowedUserStatuses()` и
`StatusGroupTaskTable`. Объектная модель `Order` права не проверяет: загрузка и
`save()` доступны без проверки. Проверяйте права до загрузки и изменения.

## Чеки и кассы

- Кассы — `Bitrix\Sale\Cashbox\Manager`.
- Чеки — `CheckManager`, `Internals\CashboxCheckTable`.
- Чек связывает заказ, оплату, отгрузку и кассу.
- Автоматически чек ставится в очередь при оплате или списании и создаётся в
  конце `Order::save()`.
- Статусы: `N` — ожидает, `P` — печать начата, `Y` — успешно, `E` — ошибка.
- `P` не подтверждает фискализацию; критерий успеха — `Y`.
- Повторная печать — `CheckManager::reprint()`.
- Ссылка на чек — `getLastPrintableCheckInfo()`.
- Чеки заказа — `Order::getPrintedChecks()`.
- Своя касса — наследник `Cashbox` с `buildCheckQuery()`.
- Не пишите в `CashboxCheckTable` напрямую: обходятся подбор кассы, валидация,
  события и журнал.
- Ошибка генерации чека может стать предупреждением `Order::save()` и пометить
  заказ как `MARKED`.

## Отчёты, уведомления, печать и обмен

Отчёты:

- источники — `OrderTable`, `BasketTable`, `PaymentTable`, `ShipmentTable`,
  `BuyerStatistic`;
- архив читается отдельно через `Archive\Manager`;
- не соединяйте несколько коллекций 1:N в одном запросе;
- исключайте системные отгрузки;
- не смешивайте `PAYED` заказа и `PAID` конкретной оплаты;
- для больших выборок используйте `select`, `limit` и порционную обработку.

Уведомления:

- штатные письма формирует `Bitrix\Sale\Notify`;
- события: `SALE_NEW_ORDER`, `SALE_ORDER_PAID`, `SALE_ORDER_CANCEL`,
  `SALE_ORDER_DELIVERY`, `SALE_ORDER_TRACKING_NUMBER`;
- собственное письмо — `Bitrix\Main\Mail\Event::send()`;
- сайт письма берите из заказа, а не из текущего запроса;
- защищайте отправку от повторов.

Печатные формы:

- шаблоны — `/bitrix/admin/reports/` и `/bitrix/modules/sale/reports/`;
- в шаблоне доступен `$order`;
- печать только читает данные и не вызывает `save()`.

Обмен:

- штатный обмен с 1С — `/bitrix/admin/1c_exchange.php?type=sale`;
- для собственной интеграции храните таблицу соответствия ID;
- маппинг статусов и свойств задавайте явно;
- не используйте `ACCOUNT_NUMBER` как ключ синхронизации;
- защищайтесь от петли «импорт → событие → экспорт»;
- отмечайте сообщение обработанным только после успешного `save()`.

## Производительность

- Для списков используйте `OrderTable::getList()` с `select`, `filter`,
  `order` и `limit`.
- Не вызывайте `Order::load()` в цикле по большому списку.
- Связанные данные загружайте пакетно по массиву `ORDER_ID`: корзину, оплаты,
  отгрузки, свойства.
- Не соединяйте несколько коллекций 1:N одним `JOIN`.
- Для общего состояния заказа достаточно `PAYED`/`DEDUCTED` в `OrderTable`;
  коллекции нужны только для деталей.
- Загружайте `Order` только для изменения; для чтения хватает ORM.
- Один заказ — одна загрузка, одно изменение коллекций, один `save()`.
- Не вызывайте `doFinalAction(true)` после каждого поля.
- Резерв и списание выполняйте средствами объектной модели.
- Кешируйте только стабильные результаты чтения, не объект заказа.
- Архивные заказы учитывайте отдельным источником.
- Для пакетной обработки фиксируйте последний успешно обработанный ID, а не
  последний прочитанный.
- Транзакцию используйте на один заказ или логически неделимую группу.

## Частые ошибки

- `OrderTable::update()`, `PaymentTable::update()` или `ShipmentTable::update()`
  вместо объектной модели.
- Создание оплаты или отгрузки отдельной записью, а не через коллекцию заказа.
- `Basket::save()` для корзины сохранённого заказа.
- `Order::setBasket()` на сохранённом заказе.
- Ручное заполнение цены товара каталога вместо провайдера.
- Добавление родительского товара вместо торгового предложения.
- `Order::load()` по `ACCOUNT_NUMBER` вместо внутреннего `ID`.
- Проверка только `isSuccess()` без `getWarningMessages()`.
- Игнорирование `MARKED` и `SALE_ORDER_CONSISTENCY_CHANGED_ERROR`.
- Изменение суммы оплаченной оплаты или удаление оплаченной оплаты.
- Удаление отгруженной отгрузки обычным `delete()`.
- `doFinalAction(true)` после каждого изменения и несколько `save()` подряд.
- Прямая запись в таблицы резервов, чеков и значений свойств.
- Смешивание скидок `sale` и `catalog` и их купонов.
- Проверка прав после загрузки заказа, а не до неё.
- `Order::save()` из `OnSaleOrderSaved` и рекурсия обработчиков.
- Ожидание, что `setReturn()` только меняет флаг.
- Ожидание, что `Payment::setPaid()` сразу создаёт фискальный чек.
- Отчёт без учёта архива и с `JOIN` нескольких коллекций.
- Кеширование объекта `Order` и его коллекций.

## Готовые команды

- `sale:info` — типы плательщиков, оплаты, доставки, цены, склады, валюты,
  единицы измерения, НДС и статусы.
- `sale:order.list`, `sale:order.get` — список и карточка заказа.
- `sale:basket.list` — корзина заказа или пользователя.
- `sale:order-payment.list`, `sale:order-shipment.list` — оплаты и отгрузки.
- `sale:order-status.list`, `sale:person-type.list`,
  `sale:order-property.list` — справочники магазина.
- `sale:order.update`, `sale:order.add`, `sale:order.delete` — изменение
  заказов.
- `sale:order-payment.delete`, `sale:order-shipment.delete` — удаление
  неоплаченных оплат и неотгруженных отгрузок.

Для пошаговой обработки заказа используйте навык `order-processing`.

## Где смотреть исходники и документацию

Документация:

- `skills/framework-docs/docs/modules-sale/overview.md`
- `skills/framework-docs/docs/modules-sale/architecture.md`
- `skills/framework-docs/docs/modules-sale/choose-sale-api.md`
- `skills/framework-docs/docs/modules-sale/basket.md`
- `skills/framework-docs/docs/modules-sale/order-create.md`
- `skills/framework-docs/docs/modules-sale/order-update.md`
- `skills/framework-docs/docs/modules-sale/order-checkout-component.md`
- `skills/framework-docs/docs/modules-sale/payments.md`
- `skills/framework-docs/docs/modules-sale/delivery-shipments.md`
- `skills/framework-docs/docs/modules-sale/delivery-requests.md`
- `skills/framework-docs/docs/modules-sale/properties.md`
- `skills/framework-docs/docs/modules-sale/statuses-events.md`
- `skills/framework-docs/docs/modules-sale/discounts-coupons.md`
- `skills/framework-docs/docs/modules-sale/sale-settings.md`
- `skills/framework-docs/docs/modules-sale/buyers-accounts.md`
- `skills/framework-docs/docs/modules-sale/permissions.md`
- `skills/framework-docs/docs/modules-sale/cashbox-checks.md`
- `skills/framework-docs/docs/modules-sale/reservation-deduct.md`
- `skills/framework-docs/docs/modules-sale/performance.md`
- `skills/framework-docs/docs/modules-sale/archive.md`
- `skills/framework-docs/docs/modules-sale/reports.md`
- `skills/framework-docs/docs/modules-sale/order-notifications.md`
- `skills/framework-docs/docs/modules-sale/order-documents.md`
- `skills/framework-docs/docs/modules-sale/exchange-import-export.md`
- `skills/framework-docs/docs/modules-sale/locations-taxes.md`

Исходники:

- `bitrix/modules/sale/lib/order.php`, `orderbase.php` — заказ;
- `bitrix/modules/sale/lib/basket.php`, `basketitem.php` — корзина;
- `bitrix/modules/sale/lib/payment.php`, `shipment.php`,
  `shipmentitem.php` — оплаты и отгрузки;
- `bitrix/modules/sale/lib/property.php`, `propertyvalue.php` — свойства;
- `bitrix/modules/sale/lib/internals/` — ORM-таблицы заказа;
- `bitrix/modules/sale/lib/paysystem/`, `delivery/`, `cashbox/`,
  `discount/`, `archive/` — подсистемы;
- `bitrix/modules/sale/general/order.php` — права `CSaleOrder`;
- `bitrix/modules/sale/lib/configuration.php` — настройки резервирования
  и складов.

Связанные навыки:

- `shop-template` — публичные страницы магазина и шаблоны компонентов;
- `catalog-setup` — каталог, торговые предложения и склады;
- `price-stock-update` — цены и остатки;
- `order-processing` — команды просмотра и изменения заказа;
- `iblock` — инфоблоки и свойства товаров;
- `components` — `sale.order.ajax`, корзина и другие компоненты.
