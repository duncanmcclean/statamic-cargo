# Changelog

## v1.20.6 (2026-12-30)

### What's fixed
- Clarify free migration eligibility for Simple Commerce customers [#410](https://github.com/duncanmcclean/statamic-cargo/pull/410) by @duncanmcclean
- Return a validation error when the discount code is an array [#413](https://github.com/duncanmcclean/statamic-cargo/pull/413) by @v-Woody
- Bump shivammathur/setup-php from 2.40.0 to 2.41.0 in the github-actions group [#411](https://github.com/duncanmcclean/statamic-cargo/pull/411) by @dependabot



## v1.20.5 (2026-12-19)

### What's fixed
- Exclude timeline events from "Order updated" events [#402](https://github.com/duncanmcclean/statamic-cargo/pull/402) by @JasperWelsing
- Respect order permissions in the Orders fieldtype [#404](https://github.com/duncanmcclean/statamic-cargo/pull/404) by @duncanmcclean
- Trim product data in cart API responses [#403](https://github.com/duncanmcclean/statamic-cargo/pull/403) by @duncanmcclean
- Use the cart's site when adding products to the cart [#405](https://github.com/duncanmcclean/statamic-cargo/pull/405) by @duncanmcclean
- Recalculate the cart at checkout [#406](https://github.com/duncanmcclean/statamic-cargo/pull/406) by @duncanmcclean
- Prevent concurrent checkouts from overselling stock [#408](https://github.com/duncanmcclean/statamic-cargo/pull/408) by @duncanmcclean
- Require a shipping option for physical products at checkout [#407](https://github.com/duncanmcclean/statamic-cargo/pull/407) by @duncanmcclean



## v1.20.4 (2026-12-12)

### What's fixed
- Write the checkout hot file inside the build directory [#388](https://github.com/duncanmcclean/statamic-cargo/pull/388) by @duncanmcclean
- Apply discounts to line item totals when no tax applies [#389](https://github.com/duncanmcclean/statamic-cargo/pull/389) by @duncanmcclean
- Fix refund, checkout, discount and money field bugs [#390](https://github.com/duncanmcclean/statamic-cargo/pull/390) by @duncanmcclean
- Use the order's guest customer when converting to a user [#392](https://github.com/duncanmcclean/statamic-cargo/pull/392) by @duncanmcclean
- Validate variant when updating a line item [#394](https://github.com/duncanmcclean/statamic-cargo/pull/394) by @duncanmcclean
- Fix tag, checkout and widget bugs [#391](https://github.com/duncanmcclean/statamic-cargo/pull/391) by @duncanmcclean
- Fix Control Panel search, order import and Simple Commerce migration bugs [#396](https://github.com/duncanmcclean/statamic-cargo/pull/396) by @duncanmcclean
- Prevent concurrent checkouts from exceeding a discount's maximum uses [#399](https://github.com/duncanmcclean/statamic-cargo/pull/399) by @duncanmcclean



## v1.20.3 (2026-12-10)

### What's fixed
- Check payment intent status in Stripe webhooks [#386](https://github.com/duncanmcclean/statamic-cargo/pull/386) by @duncanmcclean
- Bump actions/setup-node from 7.1.0 to 7.2.0 in the github-actions group [#385](https://github.com/duncanmcclean/statamic-cargo/pull/385) by @dependabot



## v1.20.2 (2026-12-09)

### What's fixed
- Register JSON translations before application boot [#383](https://github.com/duncanmcclean/statamic-cargo/pull/383) by @florianbouvot
- Translate order export and refund controls [#382](https://github.com/duncanmcclean/statamic-cargo/pull/382) by @florianbouvot



## v1.20.1 (2026-12-03)

### What's fixed
- Fix Refunded Orders widget counting unrefunded orders [#378](https://github.com/duncanmcclean/statamic-cargo/pull/378) by @duncanmcclean
- Bump actions/create-github-app-token from 3.3.0 to 3.4.0 in the github-actions group [#376](https://github.com/duncanmcclean/statamic-cargo/pull/376) by @dependabot



## v1.20.0 (2026-11-24)

### What's new
- PHP 8.6 Compatibility [#354](https://github.com/duncanmcclean/statamic-cargo/pull/354) by @duncanmcclean
- Refund payment when cancelling an order [#374](https://github.com/duncanmcclean/statamic-cargo/pull/374) by @duncanmcclean

### What's fixed
- Format refund amounts in order timeline [#373](https://github.com/duncanmcclean/statamic-cargo/pull/373) by @duncanmcclean



## v1.19.0 (2026-11-21)

### What's new
- Refactor tax calculation to allow whole cart calculations [#370](https://github.com/duncanmcclean/statamic-cargo/pull/370) by @duncanmcclean



## v1.18.1 (2026-11-21)

### What's fixed
- Avoid matching orders when cart has no ID [#368](https://github.com/duncanmcclean/statamic-cargo/pull/368) by @duncanmcclean



## v1.18.0 (2026-11-17)

### What's new
- Allow install command to run non-interactively [#363](https://github.com/duncanmcclean/statamic-cargo/pull/363) by @duncanmcclean
- Add a base tax driver class, and pass the cart to tax drivers [#364](https://github.com/duncanmcclean/statamic-cargo/pull/364) by @duncanmcclean
- Allow extending the cart fingerprint [#365](https://github.com/duncanmcclean/statamic-cargo/pull/365) by @duncanmcclean



## v1.17.2 (2026-11-13)

### What's fixed
- Prevent payment webhooks from updating orders during checkout [#361](https://github.com/duncanmcclean/statamic-cargo/pull/361) by @duncanmcclean



## v1.17.1 (2026-11-09)

### What's fixed
- Refund paid Mollie payments that were replaced by a newer payment [#356](https://github.com/duncanmcclean/statamic-cargo/pull/356) by @terminalstate
- Prevent unpublished products from being purchased [#358](https://github.com/duncanmcclean/statamic-cargo/pull/358) by @duncanmcclean
- Bump the github-actions group with 4 updates [#353](https://github.com/duncanmcclean/statamic-cargo/pull/353) by @dependabot



## v1.17.0 (2026-11-04)

### What's new
- Add save button options to discounts [#340](https://github.com/duncanmcclean/statamic-cargo/pull/340) by @duncanmcclean
- Add a maximum line item quantity [#347](https://github.com/duncanmcclean/statamic-cargo/pull/347) by @duncanmcclean

### What's fixed
- Only pass relevant config to the packing slip view [#342](https://github.com/duncanmcclean/statamic-cargo/pull/342) by @duncanmcclean
- Improve Stripe refund webhook handling [#344](https://github.com/duncanmcclean/statamic-cargo/pull/344) by @duncanmcclean
- Respect payment gateway availability during checkout [#343](https://github.com/duncanmcclean/statamic-cargo/pull/343) by @duncanmcclean
- Tidy up line item metadata handling [#345](https://github.com/duncanmcclean/statamic-cargo/pull/345) by @duncanmcclean
- Rate limit frontend cart and checkout endpoints [#346](https://github.com/duncanmcclean/statamic-cargo/pull/346) by @duncanmcclean
- Only accept updatable customer fields from the frontend [#348](https://github.com/duncanmcclean/statamic-cargo/pull/348) by @duncanmcclean
- Improve handling of downloads and incomplete Mollie payments [#350](https://github.com/duncanmcclean/statamic-cargo/pull/350) by @duncanmcclean
- Improve how custom form requests are validated [#351](https://github.com/duncanmcclean/statamic-cargo/pull/351) by @duncanmcclean
- Tighten frontend cart updates [#349](https://github.com/duncanmcclean/statamic-cargo/pull/349) by @duncanmcclean



## v1.16.1 (2026-11-02)

### What's fixed
- Recreate Stripe customers and payment intents that no longer exist [#338](https://github.com/duncanmcclean/statamic-cargo/pull/338) by @duncanmcclean



## v1.16.0 (2026-10-23)

### What's new
- Add hooks for the Stripe payment intent and Mollie payment payloads [#324](https://github.com/duncanmcclean/statamic-cargo/pull/324) by @DanielDarrenJones

### What's fixed
- Acknowledge Mollie webhooks for payments that don't exist [#327](https://github.com/duncanmcclean/statamic-cargo/pull/327) by @DanielDarrenJones
- Remove cart line items whose variant no longer exists [#328](https://github.com/duncanmcclean/statamic-cargo/pull/328) by @DanielDarrenJones
- Wait for the order number lock and hold it until the order is saved [#326](https://github.com/duncanmcclean/statamic-cargo/pull/326) by @DanielDarrenJones
- Use the configured Stripe API version [#325](https://github.com/duncanmcclean/statamic-cargo/pull/325) by @DanielDarrenJones
- Use British spelling of customise in the docs [#330](https://github.com/duncanmcclean/statamic-cargo/pull/330) by @duncanmcclean
- Fix the Stripe and Dummy Blade templates in the payment gateway docs [#331](https://github.com/duncanmcclean/statamic-cargo/pull/331) by @duncanmcclean
- Show product titles on orders after products are deleted [#332](https://github.com/duncanmcclean/statamic-cargo/pull/332) by @duncanmcclean
- Bump the github-actions group with 2 updates [#329](https://github.com/duncanmcclean/statamic-cargo/pull/329) by @dependabot



## v1.15.1 (2026-10-16)

### What's fixed
- Check the variant's stock when dispatching stock events for variants [#318](https://github.com/duncanmcclean/statamic-cargo/pull/318) by @DanielDarrenJones
- Allow an empty tax class field to pass validation [#319](https://github.com/duncanmcclean/statamic-cargo/pull/319) by @DanielDarrenJones
- Return no tax class for variants of products without one [#320](https://github.com/duncanmcclean/statamic-cargo/pull/320) by @DanielDarrenJones
- Bump the github-actions group with 2 updates [#317](https://github.com/duncanmcclean/statamic-cargo/pull/317) by @dependabot



## v1.15.0 (2026-10-08)

### What's new
- Export orders as CSV [#314](https://github.com/duncanmcclean/statamic-cargo/pull/314) by @duncanmcclean

### What's fixed
- Cache country lookups in addresses [#315](https://github.com/duncanmcclean/statamic-cargo/pull/315) by @duncanmcclean



## v1.14.3 (2026-10-07)

### What's fixed
- Delete line items when deleting Eloquent orders [#311](https://github.com/duncanmcclean/statamic-cargo/pull/311) by @duncanmcclean



## v1.14.2 (2026-10-06)

### What's fixed
- Harden email address validation [#304](https://github.com/duncanmcclean/statamic-cargo/pull/304) by @duncanmcclean
- Don't save customer information onto line items when updating them [#305](https://github.com/duncanmcclean/statamic-cargo/pull/305) by @duncanmcclean
- Prevent checkout when Stripe payment was unsuccessful [#306](https://github.com/duncanmcclean/statamic-cargo/pull/306) by @duncanmcclean
- Cancel orders when Mollie payments fail or expire [#308](https://github.com/duncanmcclean/statamic-cargo/pull/308) by @duncanmcclean
- Restore stock when orders are cancelled [#307](https://github.com/duncanmcclean/statamic-cargo/pull/307) by @duncanmcclean



## v1.14.1 (2026-10-02)

### What's fixed
- Tidy up payment handling in the Mollie & Stripe gateways [#300](https://github.com/duncanmcclean/statamic-cargo/pull/300) by @duncanmcclean



## v1.14.0 (2026-09-30)

### What's new
- Add countries and default country parameters to prebuilt checkout [#297](https://github.com/duncanmcclean/statamic-cargo/pull/297) by @duncanmcclean

### What's fixed
- Fix error when custom order blueprint has sections without a display [#296](https://github.com/duncanmcclean/statamic-cargo/pull/296) by @duncanmcclean
- Bump jbrooksuk/laravel-forge-action from 1.0.4 to 2.0.0 in the github-actions group [#294](https://github.com/duncanmcclean/statamic-cargo/pull/294) by @dependabot



## v1.13.3 (2026-09-17)

### What's fixed
- Add French translations [#291](https://github.com/duncanmcclean/statamic-cargo/pull/291) by @florianbouvot
- Bump zizmorcore/zizmor-action from 0.6.3 to 0.6.4 in the github-actions group [#292](https://github.com/duncanmcclean/statamic-cargo/pull/292) by @dependabot



## v1.13.2 (2026-09-14)

### What's fixed
- Translate state names [#289](https://github.com/duncanmcclean/statamic-cargo/pull/289) by @duncanmcclean



## v1.13.1 (2026-09-14)

### What's fixed
- Compare order dates by value in dirty state checks [#286](https://github.com/duncanmcclean/statamic-cargo/pull/286) by @duncanmcclean



## v1.13.0 (2026-09-12)

### What's new
- Publish an "order shipped" email during install [#278](https://github.com/duncanmcclean/statamic-cargo/pull/278) by @duncanmcclean
- Support metadata fields on line items [#280](https://github.com/duncanmcclean/statamic-cargo/pull/280) by @duncanmcclean
- Add "Free Shipping" discount type [#281](https://github.com/duncanmcclean/statamic-cargo/pull/281) by @duncanmcclean

### What's fixed
- Always make Tax Classes available, regardless of tax driver [#282](https://github.com/duncanmcclean/statamic-cargo/pull/282) by @duncanmcclean
- Show shipping before discounts in order summaries [#283](https://github.com/duncanmcclean/statamic-cargo/pull/283) by @duncanmcclean
- Bump zizmorcore/zizmor-action from 0.6.2 to 0.6.3 in the github-actions group [#277](https://github.com/duncanmcclean/statamic-cargo/pull/277) by @dependabot



## v1.12.0 (2026-09-07)

### What's new
- Add support for per-site default tax addresses [#275](https://github.com/duncanmcclean/statamic-cargo/pull/275) by @duncanmcclean



## v1.11.2 (2026-08-28)

### What's fixed
- Fix falsy values being dropped from product variant options [#270](https://github.com/duncanmcclean/statamic-cargo/pull/270) by @duncanmcclean



## v1.11.1 (2026-08-18)

### What's fixed
- Fix timezone drift on `date` when saving Eloquent orders [#269](https://github.com/duncanmcclean/statamic-cargo/pull/269) by @duncanmcclean



## v1.11.0 (2026-08-17)

### What's new
- Add ability to customize JSON API responses [#266](https://github.com/duncanmcclean/statamic-cargo/pull/266) by @duncanmcclean

### What's fixed
- Bump zizmorcore/zizmor-action from 0.6.1 to 0.6.2 in the github-actions group [#265](https://github.com/duncanmcclean/statamic-cargo/pull/265) by @dependabot



## v1.10.1 (2026-07-30)

### What's fixed
- Fix duplicate field exception when overriding a default `product_variants` option field [#263](https://github.com/duncanmcclean/statamic-cargo/pull/263) by @duncanmcclean
- Bump the github-actions group with 2 updates [#262](https://github.com/duncanmcclean/statamic-cargo/pull/262) by @dependabot



## v1.10.0 (2026-07-25)

### What's new
- Add a default address for estimating taxes [#260](https://github.com/duncanmcclean/statamic-cargo/pull/260) by @duncanmcclean



## v1.9.0 (2026-07-24)

### What's new
- Add Fields filter to orders listing [#258](https://github.com/duncanmcclean/statamic-cargo/pull/258) by @duncanmcclean
- Add a "Delivered" order status [#257](https://github.com/duncanmcclean/statamic-cargo/pull/257) by @duncanmcclean

### What's fixed
- Fix incorrect payment status when migrating orders [#256](https://github.com/duncanmcclean/statamic-cargo/pull/256) by @duncanmcclean
- Bump zizmorcore/zizmor-action from 0.5.7 to 0.6.0 in the github-actions group [#255](https://github.com/duncanmcclean/statamic-cargo/pull/255) by @dependabot



## v1.8.0 (2026-07-18)

### What's new
- Make Stripe capture method configurable [#251](https://github.com/duncanmcclean/statamic-cargo/pull/251) by @duncanmcclean



## v1.7.10 (2026-07-18)

### What's fixed
- Shallow augment nested entries on line item products [#249](https://github.com/duncanmcclean/statamic-cargo/pull/249) by @duncanmcclean



## v1.7.9 (2026-07-06)

### What's fixed
- Make Eloquent cart deletion null-safe [#247](https://github.com/duncanmcclean/statamic-cargo/pull/247) by @v-Woody



## v1.7.8 (2026-07-02)

### What's fixed
- Don't corrupt `Site::current()` when resolving the cart's site [#241](https://github.com/duncanmcclean/statamic-cargo/pull/241) by @duncanmcclean
- Re-resolve shipping option price when recalculating totals [#242](https://github.com/duncanmcclean/statamic-cargo/pull/242) by @duncanmcclean
- Don't include the current time in the cart fingerprint [#243](https://github.com/duncanmcclean/statamic-cargo/pull/243) by @duncanmcclean
- Eager load line items and add indexes to `cargo_orders` table [#244](https://github.com/duncanmcclean/statamic-cargo/pull/244) by @duncanmcclean
- Harden customer information handling [#245](https://github.com/duncanmcclean/statamic-cargo/pull/245) by @duncanmcclean
- Bump zizmorcore/zizmor-action from 0.5.6 to 0.5.7 in the github-actions group [#239](https://github.com/duncanmcclean/statamic-cargo/pull/239) by @dependabot



## v1.7.7 (2026-06-30)

### What's fixed
- Dispatch OrderStatusUpdated event for Eloquent orders [#237](https://github.com/duncanmcclean/statamic-cargo/pull/237) by @duncanmcclean



## v1.7.6 (2026-06-29)

### What's fixed
- Clear stale discount_breakdown in ResetTotals [#235](https://github.com/duncanmcclean/statamic-cargo/pull/235) by @v-Woody



## v1.7.5 (2026-06-29)

### What's fixed
- Fix overriding repositories when storing data in the database [#233](https://github.com/duncanmcclean/statamic-cargo/pull/233) by @duncanmcclean
- Bump actions/checkout from 6.0.3 to 7.0.0 in the github-actions group [#230](https://github.com/duncanmcclean/statamic-cargo/pull/230) by @dependabot



## v1.7.4 (2026-06-22)

### What's fixed
- Fix passing `0` to `format_money` modifier [#229](https://github.com/duncanmcclean/statamic-cargo/pull/229) by @ogrosko
- Bump shivammathur/setup-php from 2.37.1 to 2.37.2 in the github-actions group [#228](https://github.com/duncanmcclean/statamic-cargo/pull/228) by @dependabot



## v1.7.3 (2026-06-13)

### What's fixed
- Fix error when editing tax zones with numeric tax class handles [#226](https://github.com/duncanmcclean/statamic-cargo/pull/226) by @duncanmcclean
- Bump actions/checkout from 6.0.2 to 6.0.3 in the github-actions group [#227](https://github.com/duncanmcclean/statamic-cargo/pull/227) by @dependabot



## v1.7.2 (2026-06-02)

### What's fixed
- Fix cart session bleed on login/logout [#224](https://github.com/duncanmcclean/statamic-cargo/pull/224) by @duncanmcclean



## v1.7.1 (2026-06-01)

### What's fixed
- Fix order number type inconsistency when loading from YAML [#222](https://github.com/duncanmcclean/statamic-cargo/pull/222) by @duncanmcclean



## v1.7.0 (2026-05-26)

### What's new
- Make country & state selects searchable in the pre-built checkout [#217](https://github.com/duncanmcclean/statamic-cargo/pull/217) by @duncanmcclean

### What's fixed
- Focus first input when moving between steps in the pre-built checkout [#218](https://github.com/duncanmcclean/statamic-cargo/pull/218) by @duncanmcclean
- Various accessibility tweaks to the pre-built checkout [#219](https://github.com/duncanmcclean/statamic-cargo/pull/219) by @duncanmcclean
- Relationship fieldtype adjustments [#220](https://github.com/duncanmcclean/statamic-cargo/pull/220) by @duncanmcclean



## v1.6.4 (2026-05-21)

### What's fixed
- Fix: read from `cargo.*` config namespace for tax driver checks [#213](https://github.com/duncanmcclean/statamic-cargo/pull/213) by @v-Woody



## v1.6.3 (2026-05-19)

### What's fixed
- Fix orphaned files when orders, carts, or discounts are resaved [#210](https://github.com/duncanmcclean/statamic-cargo/pull/210) by @duncanmcclean



## v1.6.2 (2026-05-18)

### What's fixed
- Add `.npmrc` file [#201](https://github.com/duncanmcclean/statamic-cargo/pull/201) by @duncanmcclean
- Pin GitHub Actions to commit SHAs and add Dependabot config [#203](https://github.com/duncanmcclean/statamic-cargo/pull/203) by @duncanmcclean
- Fix CartShippingController throwing ValidationException with a string [#206](https://github.com/duncanmcclean/statamic-cargo/pull/206) by @eugene-karuna
- Fix order search with separate first & last name fields [#208](https://github.com/duncanmcclean/statamic-cargo/pull/208) by @duncanmcclean
- Bump the github-actions group with 5 updates [#204](https://github.com/duncanmcclean/statamic-cargo/pull/204) by @dependabot



## v1.6.1 (2026-05-12)

### What's fixed
- Prevent errors when viewing orders with deleted products [#200](https://github.com/duncanmcclean/statamic-cargo/pull/200) by @duncanmcclean



## v1.6.0 (2026-05-07)

### What's new
- Make it possible to customise Stripe & Mollie payment descriptions [#197](https://github.com/duncanmcclean/statamic-cargo/pull/197) by @eugene-karuna

### What's fixed
- Add German translations [#196](https://github.com/duncanmcclean/statamic-cargo/pull/196) by @eugene-karuna



## v1.5.2 (2026-05-05)

### What's fixed
- Fix discount not applied to tax calculation and Mollie line items [#193](https://github.com/duncanmcclean/statamic-cargo/pull/193) by @eugene-karuna
- Make line items count string translatable [#194](https://github.com/duncanmcclean/statamic-cargo/pull/194) by @duncanmcclean
- Fix potential race condition between webhook and order save [#195](https://github.com/duncanmcclean/statamic-cargo/pull/195) by @duncanmcclean



## v1.5.1 (2026-04-30)

### What's fixed
- Correct `DiscountCalculation` array by @duncanmcclean
- Add primary keys to UUID columns in migration stubs [#188](https://github.com/duncanmcclean/statamic-cargo/pull/188) by @duncanmcclean
- Fix Eloquent tax repositories losing handle-based keys [#189](https://github.com/duncanmcclean/statamic-cargo/pull/189) by @duncanmcclean



## v1.5.0 (2026-04-27)

### What's new
- Support storing discounts in the database [#184](https://github.com/duncanmcclean/statamic-cargo/pull/184) by @duncanmcclean
- Support storing tax classes & zones in the database [#185](https://github.com/duncanmcclean/statamic-cargo/pull/185) by @duncanmcclean
- Add `cargo:database` command [#186](https://github.com/duncanmcclean/statamic-cargo/pull/186) by @duncanmcclean



## v1.4.0 (2026-04-21)

### What's new
- Add PreventRequestForgery to CSRF middleware exclusion for Laravel 13 [#182](https://github.com/duncanmcclean/statamic-cargo/pull/182) by @v-Woody



## v1.3.4 (2026-04-20)

### What's fixed
- Remove return type from query builder `column()` [#180](https://github.com/duncanmcclean/statamic-cargo/pull/180) by @v-Woody
- Fix AugmentedOrder::downloads() calling undefined method [#178](https://github.com/duncanmcclean/statamic-cargo/pull/178) by @v-Woody



## v1.3.3 (2026-04-20)

### What's fixed
- Add missing 'path' to Discount queryableMethods [#175](https://github.com/duncanmcclean/statamic-cargo/pull/175) by @Jamesking56



## v1.3.2 (2026-04-14)

### What's fixed
- Harden query value resolution [#173](https://github.com/duncanmcclean/statamic-cargo/pull/173) by @duncanmcclean



## v1.3.1 (2026-04-13)

### What's fixed
- Upgrade to Vite 8 [#172](https://github.com/duncanmcclean/statamic-cargo/pull/172) by @duncanmcclean



## v1.3.0 (2026-04-07)

### What's new
- Support additional methods in custom form requests [#169](https://github.com/duncanmcclean/statamic-cargo/pull/169) by @duncanmcclean
- Add `always_checkout_as_guest` config option [#170](https://github.com/duncanmcclean/statamic-cargo/pull/170) by @duncanmcclean

### What's fixed
- Update installation command for Cargo in migration guide [#163](https://github.com/duncanmcclean/statamic-cargo/pull/163) by @marcorieser
- Fix amount off discount calculation when not perfectly divisible [#168](https://github.com/duncanmcclean/statamic-cargo/pull/168) by @duncanmcclean



## v1.2.3 (2026-04-04)

### What's fixed
- Add `LineItem` to serializable classes allowlist [#162](https://github.com/duncanmcclean/cargo/pull/162) by @duncanmcclean



## v1.2.2 (2026-04-03)

### What's fixed
- Add serializable classes to allowlist [#159](https://github.com/duncanmcclean/cargo/pull/159) by @duncanmcclean
- Harden OrderBys [#160](https://github.com/duncanmcclean/cargo/pull/160) by @duncanmcclean



## v1.2.1 (2026-03-20)

### What's fixed
- Avoid error when product in cart is deleted [#154](https://github.com/duncanmcclean/cargo/pull/154) by @duncanmcclean
- Harden cart redirects [#155](https://github.com/duncanmcclean/cargo/pull/155) by @duncanmcclean
- Use select mode for tax class field [#156](https://github.com/duncanmcclean/cargo/pull/156) by @duncanmcclean
- Fix error from states field when editing tax class [#157](https://github.com/duncanmcclean/cargo/pull/157) by @duncanmcclean



## v1.2.0 (2026-03-17)

### What's new
- Supports Laravel 13 [#142](https://github.com/duncanmcclean/cargo/pull/142) by @duncanmcclean



## v1.1.2 (2026-03-16)

### What's fixed
- Change discount name to title in migration [#151](https://github.com/duncanmcclean/cargo/pull/151) by @Web10-Joris



## v1.1.1 (2026-03-07)

### What's fixed
- Add conditional capture for payment intent #143 by @Jamesking56
- Dump redundant sum method and require `statamic/cms` version 6.5 #146 by @marcorieser



## v1.1.0 (2026-02-20)

### What's new
- Add "Cancellation Reason" input to order details #138 by @duncanmcclean

### What's fixed
- Bump `mollie/mollie-api-php` #141 by @duncanmcclean
- Create orders via webhook when necessary #139 by @duncanmcclean
- Fix error caused by deleted discount #140 by @duncanmcclean



## v1.0.1 (2026-02-12)

### What's fixed
- Fixed error migrating status log entries from the database #133 #134 by @duncanmcclean
- Handle tax classes & tax zones with numerical handles #127 #131 by @duncanmcclean



## v1.0.0 (2026-01-29)

### Cargo 1.0 is out! 📦🚀

It’s been a long time coming, but Cargo 1.0 is finally here.

Check out the launch announcement for more information: https://duncanmcclean.com/cargo-launch

If you’re migrating from Simple Commerce, see the migration guide: https://builtwithcargo.dev/docs/migrating-from-simple-commerce



## v1.0.0-beta.2 (2026-01-22)

### What's improved
- Run tests on Windows #117 by @duncanmcclean

### What's fixed
- Ensure custom address fields are available in templates #118 by @duncanmcclean



## v1.0.0-beta.1 (2026-01-19)

### What's fixed
- Move subtotal calculation to right after line item calculations #114 by @duncanmcclean



## v1.0.0-alpha.15 (2026-01-17)

**This release contains breaking changes!** You'll need to update your project's code. Please [review the list of breaking changes](https://github.com/duncanmcclean/statamic-cargo/pull/111).

### What's new
- Laravel Boost Guidelines #110 by @duncanmcclean
- Added "Redemptions Count" column to discounts listing by @duncanmcclean

### What's improved
- Addresses Refactor #111 by @duncanmcclean
- Define `entry_class` on product collections #104 by @duncanmcclean

### What's fixed
- Ensure "Amount Off" discounts are only applied once per cart #112 by @duncanmcclean
- Ignore `created_at` and `updated_at` timestamps when hydrating db carts/orders by @duncanmcclean
- Moved bindings out of command constructors by @duncanmcclean
- Test Cleanup #103 by @duncanmcclean
- Added `shipping_tax_total` field to order blueprint #102 by @duncanmcclean
- Fixed typo in cart tag docs #100 by @marcorieser



## v1.0.0-alpha.14 (2026-01-09)

### What's improved
- Improved Orders Fieldtype UX #98 by @duncanmcclean
- Added `generating-order-number` hook #97 by @duncanmcclean
- Implemented `OrderBlueprintFound` event #95 by @duncanmcclean
- Made `line_item_tax_total` available in templates #93 by @duncanmcclean
- Added `format_money` modifier #92 by @duncanmcclean by @duncanmcclean

### What's fixed
- Sorted out temporary JS imports #96 by @duncanmcclean
- Corrected namespace in test by @duncanmcclean
- Only filter out nulls when returning `fileData` #99 by @duncanmcclean
- Remove Bulgarian Lev from Currencies array #91 by @duncanmcclean



## v1.0.0-alpha.13 (2026-01-02)

### What's new
- Added "Pay on delivery" support #90 by @duncanmcclean

### What's fixed
- Ensure active tab is remembered in order publish form by @duncanmcclean
- Fixed payment & shipping details not showing by @duncanmcclean
- Ensure order timeline updates on save by @duncanmcclean
- Added missing import by @duncanmcclean
- Updating `payment_gateway` key alone shouldn't create timeline event by @duncanmcclean



## v1.0.0-alpha.12 (2025-12-30)

### What's new
- Widgets #89 by @duncanmcclean
- Order Timeline #88 by @duncanmcclean
- Added Ghanaian Cedi to currencies in `cargo:install` command #87 by @duncanmcclean
- PHP Actions #83 by @duncanmcclean

### What's fixed
- Prevented error when augmenting cart/order with deleted products by @duncanmcclean
- Fixed namespace of orders search test by @duncanmcclean
- Fixed undefined variable `$handle` in ServiceProvider by @duncanmcclean
- Only run tests when PHP files change #84 by @duncanmcclean
- Pre-built checkout: Re-fetch payment gateway data when grand total changes #78 by @duncanmcclean
- Reset discount total on line items when recalculating #74 by @duncanmcclean
- Tighten up email validation #73 by @duncanmcclean



## v1.0.0-alpha.11 (2025-12-03)

### What's new
- Discounts & Orders can now be searched via the Command Palette! #27 by @duncanmcclean

### What's improved
- Dropped `axios` dependency #69 by @duncanmcclean
- PHP 8.5 compatibility #68 by @duncanmcclean
- Dropped support for Laravel 11 #67 by @duncanmcclean

### What's fixed
- Fixed tax rates fieldtype #72 by @duncanmcclean
- Allow using route bindings on frontend #71 by @duncanmcclean
- Payment & Shipping Details: Border shouldn't be visible unless there are details
- Replaced usage of `Tooltip` component with `v-tooltip`
- Fixed icon for action dropdown on the order details page



## v1.0.0-alpha.10 (2025-11-01)

### What's new
- Added `new_customer` flag to orders #60 by @duncanmcclean

### What's improved
- Minor tweaks to cart and order summaries in pre-built checkout flow #63 by @duncanmcclean
- Improved UI of tax rate fields #61 #66 by @duncanmcclean
- Moved listings into page components #65 by @duncanmcclean

### What's fixed
- Fixed TailwindCSS not being generated in `cp.css` #62 by @duncanmcclean
- Fixed path to pre-built checkout Vite hot file #64 by @duncanmcclean



## v1.0.0-alpha.9 (2025-10-21)

### What's new
- All pages have been converted to Inertia #57 by @duncanmcclean

### What's improved
- Packing Slip Improvements #58 by @duncanmcclean
- `site` is now returned when augmenting carts & orders #59 by @duncanmcclean



## v1.0.0-alpha.8 (2025-10-09)

### What's fixed
- Fixed missing products in the packing slip by @duncanmcclean
- Renamed `public/checkout` directory to avoid Apache conflicts #56 by @duncanmcclean
- Fixed error when converting guest customer to user by @duncanmcclean
- Pre-built checkout: Ensure address name field is pre-filled, not the line 1 field by @duncanmcclean
- Only show shipping tab when order has physical products #52 by @duncanmcclean



## v1.0.0-alpha.7 (2025-09-23)

### What's fixed
- Bind missing fieldtypes to avoid errors during the migration process #49 by @duncanmcclean
- Added note about deleting order and customer collections after migrating by @duncanmcclean
- Don't assume the Simple Commerce `coupons` directory exists during migration #44 by @Jamesking56
- Added output to `cargo:migrate:products` command #47 by @duncanmcclean
- Fixed `undefined array key "title"` error when migrating taxes #43 by @duncanmcclean
- Removed `tailwindcss` plugin from Vite config by @duncanmcclean



## v1.0.0-alpha.6 (2025-09-16)

### What's fixed
- Allow saving decimal tax rates #41 by @duncanmcclean



## v1.0.0-alpha.5 (2025-09-13)

### What's changed
- Corrected path to `@statamic/cms` npm package by @duncanmcclean
- Updated some imports & changed how CSS is built, after changes in Statamic #35 by @duncanmcclean

### What's fixed
- Fixed incorrect name for config file in docs #34 by @FR6



## v1.0.0-alpha.4 (2025-09-08)

### What's new
- Pre-built Checkout: Names on addresses are now pre-filled with the customer's name by @duncanmcclean

### What's fixed
- Fixed type in disallowed keys array in `CartLineItemsController` by @duncanmcclean
- Ensure that `first_name`, `last_name` and `email` keys aren't persisted in cart data by @duncanmcclean
- Fixed issue where guest customers weren't being augmented properly in JSON API #33 by @duncanmcclean
- Removed duplicate icons #32 by @duncanmcclean
- Checkout views are now ignored when building CSS for the Control Panel by @duncanmcclean



## v1.0.0-alpha.3 (2025-08-22)

### What's fixed
- Fix undefined variable in `CodeInjection` #30



## v1.0.0-alpha.2 (2025-08-22)

### What's fixed
- The `Schedule` facade is now imported scheduled commands are added during `cargo:install`
- Fixed name input on dummy payment form when user's name isn't separated into first & last name fields
- Fixed converted carts being assigned to users #29 by @duncanmcclean
- Fixed error in discounting logic
- Fixed missing title on default tax class
- Added `value="1"` to quantity input in examples on the docs
- Fixed border in dark mode (in shipping & payment detail fieldtypes)
- Fixed error where pre-built checkout page would break as soon as you start your own Vite server



## v1.0.0-alpha.1 (2025-08-21)

This is the first alpha of **Cargo**, the natural evolution of Simple Commerce! 🚀

To learn more about Cargo, please visit the [Cargo documentation](https://builtwithcargo.dev).