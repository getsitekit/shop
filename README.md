# sitekit/shop

单商户 B2C 交易扩展：商品、SKU、购物车、结算、订单、线下支付、发货、退款、评价、发票、售后工单与对账导出。首期面向生鲜，但交易核心保持通用，可通过配置与 Profile 复用于普通实体、数字商品和服务类商品。

- 扩展标识：`sitekit/shop`
- 版本：`0.1.4`
- 扩展 API：`7`
- 依赖内核：Sitekit `0.1.4+`
- 金额单位：整数分；重量单位：整数克

## 1. 能力范围

| 模块 | 能力 |
| --- | --- |
| 商品 | 商品、SKU、图片、分类、SEO、上下架、批量操作 |
| 前台 | 商品列表/分类/搜索/详情、购物车、结算、订单查询 |
| 订单 | 服务端报价、事务下单、库存扣减、幂等、订单查询 token |
| 支付 | 银行转账、微信转账、货到付款、人工确认、凭证上传、支付宝电脑网站支付 |
| 售后 | 发货、物流、取消、整单/部分退款、退款申请、售后工单与消息 |
| 评价 | 已完成订单项评价、后台审核/驳回、商家回复、商品页均分展示 |
| 发票 | 下单填写个人/企业抬头与邮箱、后台开票/驳回 |
| 运营 | 订单列表/详情/拣货单、经营概览、CSV 对账导出 |
| 内容入口 | 商品搜索、站点地图、`Product` 结构化数据 |
| 用户中心 | 我的订单、我的售后、订单详情、退款申请、评价与售后申请 |
| 通知 | 新订单→管理员；支付/发货/退款→客户 |

不包含：多商户、多站点、多币种、税务引擎、优惠券/拼团/秒杀；微信支付尚未接入，在线支付目前支持支付宝电脑网站支付（需在后台设置中配置应用凭据）。

## 2. 安装与启用

```powershell
# 1. 启用扩展并执行数据库迁移
php sitekit extension:enable sitekit/shop
php sitekit migrate

# 2. 发布前后台静态资源
php sitekit assets:publish --force

# 3. 清理缓存
php sitekit clearcache

# 4. 自检
php sitekit extension:check shop
```

安装后：

1. 在「后台 → 用户 → 角色」为运营角色勾选所需能力：
   - `shop.products.manage`：商品与 SKU
   - `shop.categories.manage`：商品分类
   - `shop.orders.manage`：订单、发货、退款
   - `shop.reviews.manage`：评价审核与回复
   - `shop.invoices.manage`：发票开票与驳回
   - `shop.after-sales.manage`：售后工单、消息与退款
   - `shop.reports.export`：报表与导出
2. 在「后台 → 系统 → 设置 → 商店」填写店铺名称、收款账户、运费与通知开关。
3. 创建商品分类与商品，发布后即可在 `/shop` 访问。

后台商品、订单、评价、发票、售后均使用与核心一致的 Vue 管理界面（列表筛选、分页、通知与操作），评价/发票/售后通过 `api/shop/admin/*` JSON 接口读写。

### 数据表

扩展自包含 14 张表：`shop_product`、`shop_product_sku`、`shop_cart`、`shop_cart_item`、`shop_order`、`shop_order_item`、`shop_payment`、`shop_refund`、`shop_inventory_log`、`shop_order_event`、`shop_review`、`shop_invoice`、`shop_after_sale`、`shop_after_sale_message`。迁移位于 `migrations/`，按文件名顺序执行且幂等。

## 3. 配置说明

配置位于 `composer.json` 的 `settings/1` 能力载荷（`extra.sitekit.capabilities.provide["settings/1"].defaults`），可在后台设置中覆盖。

```php
'currency' => 'CNY',
'store' => ['name' => '', 'phone' => '', 'email' => ''],
'product' => ['per_page' => 12, 'profile' => 'general'],
'cart' => ['session_key' => 'shop_cart', 'max_quantity' => 99],
'checkout' => [
    'require_login' => true,
    'shipping_fee' => 0,              // 运费，分
    'free_shipping_threshold' => 0,   // 满额包邮，分；0 表示关闭
    'payment_methods' => ['bank_transfer', 'wechat_transfer', 'cod'],
    'delivery_methods' => ['shipping', 'local_delivery'],
],
'payment' => [
    'manual' => [
        'bank' => ['account_name' => '', 'bank_name' => '', 'account_no' => ''],
        'wechat' => ['account' => ''],
        'instructions' => '',
    ],
],
'profile' => [
    'weight_pricing' => true,
    'daily_stock' => true,
    'delivery_slots' => true,
    'weight_adjustment' => true,
    'cold_chain_note' => true,
],
'notifications' => [
    'admin_new_order' => true,
    'customer_paid' => true,
    'customer_shipped' => true,
    'customer_refunded' => true,
],
'review' => [
    'pending' => true,        // true：评价需后台审核后公开
],
'after_sale' => [
    'apply_days' => 30,       // 自下单起的售后申请窗口，0 表示不限制
],
```

要点：

- `store.email` 同时作为「无管理员账号时」的新订单兜底收件地址。
- `checkout.require_login=true` 时游客不可下单，结算接口返回 403。
- `free_shipping_threshold` 按商品小计判断；自提（`pickup`）始终免运费。
- 通知开关关闭后对应渠道不再派发，不影响订单状态。

### 通用性（Profile 与履约类型）

- 结算按购物车商品的 `fulfillment_type` 推导履约方式：`shipping` / `local_delivery` 需要收货地址并计运费；`digital` / `service` 不要求地址、不计运费，订单记录对应履约方式。
- 数字商品与服务建议使用 `stock_mode=unlimited`，下单不扣库存；付款后由后台通过状态流转完成履约，复用同一订单状态机。
- 关闭 `profile` 下的 `weight_pricing`、`delivery_slots` 后，前台商品、购物车、结算与订单不再展示重量、配送日期/时段；`daily_stock` 仅在 SKU 使用每日库存模式时生效。
- 三种商品类型只改商品字段与配置即可完成下单、支付、退款与导出，交易核心无需分支改动。

### 线下支付配置

「后台 → 设置 → 商店 → 支付」填写银行户名、开户行、账号与微信收款账号。客户在订单支付页看到转账说明，可上传支付凭证；管理员在订单详情「确认收款」后订单进入 `paid`。货到付款订单直接进入 `processing`，送达后确认收款。

## 4. 订单状态机

状态定义集中在 `OrderStateMachine`，非法流转一律抛出 400。

| 当前状态 | 允许流转 |
| --- | --- |
| `pending_payment` 待支付 | `paid`、`cancelled`、`refund_pending` |
| `paid` 已支付 | `processing`、`cancelled`、`refund_pending` |
| `processing` 处理中 | `shipped`、`cancelled`、`refund_pending` |
| `shipped` 已发货 | `completed`、`refund_pending` |
| `completed` 已完成 | `refund_pending` |
| `cancelled` 已取消 | 终态 |
| `refund_pending` 退款处理中 | `refunded`、`partially_refunded`、`paid` |
| `refunded` 已全额退款 | 终态 |
| `partially_refunded` 部分退款 | `refund_pending` |

规则：

- 每次流转写入 `shop_order_event`（时间线）并记录操作人。
- 取消订单会归还库存；已发货订单不能直接取消。
- 退款金额基于 `已收款 - 已退款` 计算，部分退款后订单为 `partially_refunded`。
- 客户在用户中心提交的退款申请只生成 `pending` 退款单并转 `refund_pending`；后台退款时复用该单据，避免重复记录。

## 5. 关键流程

### 下单

1. 前台加购（游客使用 session，登录用户落库）。
2. `/shop/checkout` 读取服务端报价（商品小计、运费、优惠、调整）。
3. `POST /api/shop/checkout` 在事务内校验商品与库存、扣减库存、写订单/订单项/订单事件、清空购物车。
4. 同一 `idempotency_key` 重复提交返回同一订单；并发下单依靠条件更新库存避免超卖。
5. 订单号不可猜测，并提供 `query_token` 查询链接；`require_login=false` 时游客可下单。

### 支付与发货

1. 转账订单：支付页展示收款信息，客户上传凭证。
2. 后台订单详情「确认收款」写入 `shop_payment`、订单事件与审计日志，订单转 `paid`。
3. 后台发货填写快递公司与单号，订单转 `shipped`，前台订单页与用户中心同步展示物流。
4. 客户收货后，后台订单详情点击「完成订单」将 `shipped` 转为 `completed`，此后客户可评价。

### 退款与导出

1. 后台订单详情可按整单或部分退款，填写原因与凭证。
2. 退款完成后订单进入 `refunded` / `partially_refunded`，并向客户发送通知。
3. 「后台 → 商店 → 报表」按状态、支付方式、日期、配送日期、关键词导出 UTF-8 BOM CSV（Excel 直接打开不乱码）。

### 评价

1. 仅 `completed` 订单的订单项可评价，每个订单项只能评价一次。
2. 默认进入待审核；后台「商店 → 评价」可通过、驳回或填写商家回复。
3. 商品页只展示已通过评价，并显示平均分与评价数量。

### 发票

1. 结算时填写发票类型（个人/企业）、抬头、税号（企业必填）与接收邮箱；未填抬头视为不需要发票。
2. 下单事务内生成待开票记录；后台「商店 → 发票」登记发票号后转为已开票，或填写原因驳回。
3. 发票信息同步展示在用户中心订单详情。

### 售后工单

1. 用户中心订单页可按整单或单个商品发起售后，填写类型、原因与描述。
2. 工单支持客户与商家消息往来，状态为待处理/处理中/已解决/已关闭。
3. 后台「商店 → 售后」可回复、流转状态，或直接从工单发起退款；退款成功后回写退款单号并转为已解决。

## 6. 前台与 SEO

- `/shop`：商品列表与分页
- `/shop/category/{slug}`：分类
- `/shop/search`：站内搜索
- `/shop/{slug}`：商品详情（SKU 选择、库存状态）
- `/shop/cart`、`/shop/checkout`：购物车与结算
- `/shop/order/{token}`：订单详情；`/shop/order/{token}/pay`：支付页
- `/user/orders`、`/user/orders/{id}`：用户中心订单、退款申请、评价与售后申请
- `/user/after-sales`、`/user/after-sales/{id}`：用户中心我的售后与消息

搜索资源标识 `shop_product`，支持全文（标题/副标题/摘要/正文）与 `filters[category]`、`filters[price]`（如 `10-50`，单位元）、`filters[available]=1`。站点地图收录商店首页、已上架商品和商品分类。商品详情输出 `Product` + `Offer/AggregateOffer` JSON-LD（价格、币种、库存状态）。

## 7. 通知

| 事件 | 接收人 | 类型 key |
| --- | --- | --- |
| 新订单 | 有 `shop.orders.manage` 权限的管理员 | `shop.order.created` |
| 支付确认 | 下单客户 | `shop.order.paid` |
| 订单发货 | 下单客户 | `shop.order.shipped` |
| 退款完成 | 下单客户 | `shop.order.refunded` |

- 注册用户走核心通知（站内 + 邮件渠道）；游客订单直接通过邮件契约发送到 `contact_email`。
- 新订单在没有管理员账号时回退发送到 `store.email`。
- 通知按「订单 + 事件（+ 退款金额）」去重；通知失败只写日志，不影响交易结果。

## 8. 运维与排障

- 金额、库存、总额全部服务端计算；前端传值只作为输入，不是权威数据。
- 订单查询依赖 `query_token`，不要在前台暴露自增 id。
- 购物车、结算、订单、支付页不参与页面缓存。
- 支付回调路由 `POST /api/shop/webhook/{provider}` 豁免 CSRF；支付宝渠道已实现 RSA 验签、app_id 校验、金额校验与重复通知幂等，测试支付默认关闭。
- 退款、支付、发货均写 PSR 日志；通知失败记录 `shop.notification.*`。
- 每日库存模式按 `daily_stock`（当日剩余）+ `daily_quota`（额度基准）双重校验；跨日由 `php sitekit shop:stock:reset-daily` 恢复额度，建议加入系统 cron 每日凌晨执行；下单时也会对跨日 SKU 兜底重置。后台「库存流水」记录下单扣减、取消/退款归还、人工调整与每日重置。
- 对账建议按订单创建时间或支付时间筛选后导出 CSV，与渠道流水逐笔核对。

## 9. 测试与质量门

```powershell
php sitekit extension:check shop
php vendor/bin/phpunit -c extensions/shop/phpunit.xml.dist
```

单元测试覆盖金额计算、重量取数、库存扣减/归还、状态机与幂等；契约测试覆盖清单、控制器、菜单、权限、搜索/通知/用户中心声明、迁移与路由属性。

端到端用例位于仓库 `tests/e2e/specs/shop.spec.ts`（Playwright），覆盖商品浏览、加购、结算、下单、后台确认、发货、退款与导出。

```powershell
cd tests/e2e
npm install
npx playwright install chromium
npx playwright test specs/shop.spec.ts
```

前台与后台资源构建：

```powershell
cd extensions/shop/js
node ..\..\..\app\js\node_modules\typescript\bin\tsc --noEmit -p tsconfig.json
node ..\..\..\app\js\node_modules\vite\bin\vite.js build --config vite.config.mjs
php sitekit assets:publish --force
php sitekit clearcache
```

## 10. 二次开发

- 新支付渠道实现 `PaymentProviderContract`，独立成包（如 `sitekit/shop-wechat`），依赖 `sitekit/shop`，不改订单模型。
- 通用字段：`product_type`、`pricing_mode`、`stock_mode`、`fulfillment_type`、`adjustment_type`、`payment_provider`。
- 生鲜差异通过 Profile 与订单项称重字段实现：`OrderItem::weight`（预估）、`actual_weight`（实称）、`effectiveWeight()`、`adjustment`。
