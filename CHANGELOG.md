# Changelog

All notable changes to this library are documented here. It follows [Semantic Versioning](https://semver.org).

## 0.6.26 - 2027-01-01

- An id that holds a slash is refused before anything is sent. The API reads an escaped slash as a plain one, so `charges->cancel('{charge}/refund-requests/{id}')` canceled the charge's refund request instead of a charge.
- An object serialized by an older version of this library, as a webhook event waiting in a queue or a charge in a cache is, can be read after an upgrade: the properties added since are read from the attributes it keeps, where reading one threw an `Error`.
- The README and doc comments say that rotating a webhook secret again after a lost answer is safe: the secret your receiver holds keeps signing until its own day is over, counted from the lost rotation. The README said it stopped at once.
- The README and doc comments say that taking an admin's role away, or removing an admin, gives the account's webhook endpoints a new signing secret, in live and test mode, the old one signing for a day: give each receiver its new secret within that day.

## 0.6.25 - 2026-12-23

- An id of `.` or `..` is refused before anything is sent. HTTP clients read it as a step along the path, so `charges->cancelRefund($charge, '..')` canceled the charge instead of its refund request.
- `var_dump()`, `print_r()` and `dd()` of the client, a service or a page no longer show the API key.
- Doc comments and the README say that Pro keeps a lower fee, in `feePercent`, rather than none, and that `iterator()` passes over objects when others leave the list it walks meanwhile, as when you archive the active payment links it gives you: collect the list first.

## 0.6.24 - 2026-12-21

- `RateLimitException` and `ServerException` carry the request's `idempotencyKey`, as `ConflictException` and `ConnectionException` already did, and so does `UnexpectedResponseException`, since a 2xx answer the library could not read may stand for a write that was carried out. A write that timed out and whose retry was refused for its rate, failed on VeliraPay's side or could not be read can be repeated safely with that key, after `retryAfter()` seconds when given.
- Every attempt of a request sends the same bytes: its body and query are written once, before the first attempt, so a retry can never be refused as a reused key with a different body.
- `Retry-After` is read only as a number of seconds or an HTTP date in GMT, and a date that does not exist, such as 31 February, is ignored rather than moved into the next month.
- Dates the API sends are read only when they are ISO 8601 and the day exists, and as null otherwise; a date and time without an offset is read in UTC. A `DateTimeInterface` you pass with microseconds is sent with them.
- A list item that is not an object throws an `UnexpectedResponseException` rather than being left out, since a shorter list could hide a charge or an invoice.
- `Page::nextPage()` returns null when the API answers with a page that does not move past the current one, as iterating already stopped.
- `charges->list()` keeps the dates of `created_from` and `created_to` as they were when the first page was fetched, whatever happens to a mutable date passed in since.
- A float of `1e12` or more is sent with every digit it takes to read back as the same number, so its cents are kept, where 14 significant digits dropped them below `1e14`.
- `WebhookEvent::isLiveMode()` is false for the sample the dashboard's "Send test event" button and `webhookEndpoints->test()` send, even to a live endpoint, whose `mode` stays `live`.
- Doc comments and the README follow the API: `charges->send()` and `invoices->send()` answer 409 once a payment is detected on any quote of the invoice, partial and late transfers included, and an invoice's `charges` lists every quote, the same coin possibly more than once.

## 0.6.23 - 2026-12-13

- `Charge::$paymentRequestQueued` says how the payment email of a charge created with `send_email` went: `true` once the queue has it, `false` when the charge was created but the queue would not take the email, so share the checkout URL or call `charges->send()` with the same id, and `null` when the API gives no outcome, as for a charge created without `send_email`. Queue acceptance does not confirm delivery to the inbox.
- A raw `request()` whose path already carries a query string keeps it: its parameters are added after the ones in the path, where they used to follow a second `?`.
- Doc comments and the README follow the API. `invoices->send()` asks for the email, which VeliraPay tries again when the queue cannot take it: `sentAt` stays `null` meanwhile, and `send()` throws a `RateLimitException` while a retry is pending. `charges->send()` needs a charge whose rate lock has not ended. The overview's `volume` is the quoted total of the charges paid in the reporting currency, while `paidCharges` and `conversionRatePercent` cover the charges created in the period in every currency. A top-up to an underpaid charge counts on time when it is seen before `expires_at` or mined no later than an hour after it.

## 0.6.22 - 2026-12-09

- `ActivityAction::RefundHashReleased` (`refund.hash_released`), logged when a refund request lets go of the transaction hash it was given because that hash came to stand for a payment, a payout or another refund of the account, so the refund waits for its transfer again.
- Doc comments and the README say what a replayed conflict from `apiKeys->update()` and `members->update()` means: the API keeps no answer to either, since who may make the change is decided on every request, so a retry after a lost answer throws a `ConflictException` whose `wasReplayed()` is `true`. The change was made then, so read the key or the member again with `list()` rather than revoking the key or repeating the change. Nothing changes at runtime.

## 0.6.21 - 2026-12-08

- `Asset::ZEC` (Zcash, on transparent addresses, live mode only) and `AddressNetwork::Zcash`, the `zcash` payout-address network, which takes a transparent `t1…` or `t3…` address or an exchange's `tex1…`; the API refuses shielded and unified addresses (`z…`, `u1…`). A coin in the enum is not necessarily on offer: `assets->list()` and `$account->acceptedAssets` say which can be paid right now.

## 0.6.20 - 2026-12-08

- Your customer can pay the processing fee on top of the price: `FeePayer` (`merchant`, `customer`), `processing_fee_paid_by` on `charges->create()`, `paymentLinks->create()` and `update()` (null follows the account), `invoices->create()` and `account->update()`'s `checkout`, and `Charge::$processingSurcharge` and `$processingFeePaidBy`, `PaymentLink::$processingFeePaidBy`, `Invoice::$processingFeePaidBy` and `Account::$checkout['processing_fee_paid_by']`. `fiatAmount` stays the price; `assetAmount` includes the fee the customer pays, which is not refundable. Nothing changes for an account that does not ask: `merchant` is the default.
- `paymentLinks->list()` takes `accepting_payments`: `true` for only the links a customer can pay on right now, `false` for only those that cannot (archived, past `expires_at` or at `max_payments`).
- `Overview::$activePaymentLinks` counts the links a customer can pay on right now, as the API now does, rather than every link with the status active.
- `events->list()` and `retrieve()` give an event's charge or invoice as it stood when the event happened, as its webhook did, for events recorded once the API keeps snapshots; older events, and the rare one whose snapshot could not be written, still give it as it is now. Nothing changes in the library.
- The API refuses an `expires_at` (coupons, payment links, invoices) that is not written as ISO 8601, such as `05/12/2027`, which it read as 12 May 2027, and a `created_from` or `created_to` such as `2026-12-5`. Dates the library writes from a date object were ISO 8601 already, so only a date passed as such a string is affected.
- `charges->simulate()` on a test charge that expired or was canceled records a late payment, announced with `charge.late_payment` and held for `charges->accept()`, and an amount with more decimal places than the coin has is refused with a validation error.
- `charges->create()` with a `coupon` that cannot be used for the payment is refused with the reason: no coupon has that code in the mode, it is switched off, or it would take the payment under the lowest price, where the API said only that the code was not valid. A customer at checkout still hears only that. On a payment link with `max_payments`, a charge awaiting payment, or underpaid and waiting for you, holds one of its places, so a new charge is refused with a validation error on `payment_link` while every place is paid or held, until a held charge expires or is canceled.
- `ActivityAction::AccountingConnected` and `AccountingDisconnected` (`accounting.connected` and `accounting.disconnected`) are removed, as the API removed them with its Xero and QuickBooks connections. The API no longer records them, and `activity->list()` filtered by either listed every entry rather than none.
- Doc comments corrected: `billing->startProPayment()` replaces a Pro payment waiting in another coin only while nothing was sent to it; once something was, it answers with that payment in its own coin, so read the coin and the amount to send from the answer. Nothing changes at runtime.

## 0.6.19 - 2026-12-02

- `apiKeys->revoke()` and `members->remove()` return normally when repeated with the same idempotency key after their answer was lost, as the library's own retry does: the API keeps no answer for them and replies with a replayed conflict saying the first request succeeded, which threw a `ConflictException` though the key was revoked or the member removed. `update()` on both still throws it.
- `ConflictException` gains `idempotencyKey`, the key the request was sent with, the one the library made up included, as `ConnectionException` has, so a caller can repeat the request under it; null for a read, or with retries off and no key given. It is an optional third argument of `ConflictException`'s own constructor, so `ApiException`'s constructor is no longer `final`.
- An API key given with whitespace around it, such as the line break at the end of a file or secret it was read from, is sent without it. Every request with one used to throw an `InvalidArgumentException` from Guzzle's PSR-7 messages, which is not a `VeliraPayException`, before anything was sent, and a key with a space in front was refused as not starting with `vp_live_` or `vp_test_`.
- `Webhook::verifySignature()`, `constructEvent()`, `constructEventFromRequest()` and `signatureHeader()` leave out the whitespace around a signing secret, such as the line break at the end of a file it was read from, which made every genuine delivery fail as not matching its signature.
- An idempotency key given with whitespace around it, such as a line break, is sent without it, rather than throwing an `InvalidArgumentException` from Guzzle's PSR-7 messages before anything was sent.
- Doc comments corrected to what the API does: `ApiKey::$createdBy` names the member the key acts for, which is whoever last gave it a sensitive permission when that is not its maker; `members->update()` and `remove()` need a key acting for a current owner, and removing a member also switches off the webhook endpoints and chat notifications they set up and withdraws their invitations; `invitations->create()` invites in the name of the member the key acts for; `charges->cancel()`, `charges->accept()` and `invoices->void()` list every case the API answers 409; `Overview::$paidCharges` counts charges created in the period that are now paid, and `$activePaymentLinks` links with the status active; `Payout::$grossAmount` and `PayoutSummary::$grossAmount` leave out the network surcharge.

## 0.6.18 - 2026-11-29

- Billing details. `Customer` gains `businessName`, `taxId` (a European VAT number comes back upper case, without separators, with its country prefix, such as `DE123456789`) and `address` (an `Address`, or null when none was given), and `customer` on `charges->create()` takes `business_name`, `tax_id` and `address`, whose `country` is required with any other part. `Invoice` gains `customerBusinessName`, `customerTaxId`, `customerAddress` and `collectBillingDetails`, which `invoices->create()` takes as `customer_business_name`, `customer_tax_id`, `customer_address` and `collect_billing_details`. `PaymentLink` gains `collectBillingDetails`, taken by `paymentLinks->create()` and `update()` as `collect_billing_details`. The new constructor arguments are last and optional.

## 0.6.17 - 2026-11-28

- `RefundRequest` gains `detectedTxid`, the transfer the chain shows at the customer's address. A refund request no longer records a transfer it found by its amount alone, since others may pay that address too: while `txid` is null, `detectedTxid` names one that fits and the status stays `awaiting_transfer` until you give it to `markRefundSent()`. `txid` is now only the hash you gave. The new constructor argument is last and optional.
- An answer whose `data` is not what was asked for is reported with `UnexpectedResponseException` rather than read. An empty list or an empty object where one resource belongs used to come back as a resource with nothing in it, not even its id, and an object where a list belongs had the objects inside it read as items. `ApiResponse` gains `dataIsList()` and `dataIsObject()`, which ask the body itself, since an empty list and an empty object decode to the same array.

## 0.6.16 - 2026-11-26

- Refund requests: `$velirapay->charges->startRefund()` sets part of a paid charge aside and, without an address, emails the customer a link to give one, then `refundRequests()`, `retrieveRefundRequest()`, `setRefundAddress()`, `markRefundSent()`, `completeRefund()`, `resendRefundLink()` and `cancelRefund()` follow it to the refund, all with the `charges:refund` permission. They return a `RefundRequest`, whose `status` is a `RefundRequestStatus` value.
- `Refund` gains `number` and `creditNoteUrl` (its credit note), `fiatAmount` (its value at the charge's locked rate) and `confirmedOnChainAt` (null when it was recorded on your word).
- Invoices take a `tax_rate` on each item and a `discount_percent` or `discount_amount` on the items, taken off before tax. Until 26 November 2026 the API ignored these three fields, so code that already sent them now bills the taxed, discounted total. `Invoice` gains `subtotal`, `discount`, `discountPercent` and `tax`, and `InvoiceItem` gains `taxRate`, all null for an invoice without a breakdown.
- Added the activity actions `refund.requested`, `refund.canceled`, `accounting.connected` and `accounting.disconnected`.

## 0.6.15 - 2026-11-24

- Added the activity actions `auth.browser_signed_out`, `auth.email_change_undone`, `claude.linked` and `claude.unlinked`, all four among the sensitive ones.
- `$charge->acceptedAt`, and `paid_at` and `accepted_at` on each of `$invoice->charges`, in the API and in webhooks: when the merchant accepted a short or late payment as paid, which is how the charge became paid, and null when the payment itself covered it. Check it before fulfilling an order, since a payment may be accepted only to refund it.
- Each entry of `$invoice->charges` gains the `paid_at` and `accepted_at` keys, so code comparing the entries whole needs the new ones.
- The unused part of a payout's network reserve is described as kept as part of the payout's network cost, which is what the settlement terms now say for every payment.

## 0.6.14 - 2026-11-20

- `Asset` includes `USDT_SOLANA` and `USDC_SOLANA`. `ActivityAction` includes team creation and deletion, account deletion, recovery code regeneration and use, and both account and personal data exports.
- Clarified how the settlement terms determine who keeps an unused payout reserve.

## 0.6.13 - 2026-11-17

- Typed checkout questions. `paymentLinks->create()` and `update()` take, for each of up to ten `custom_fields`, a `type` (a `QuestionType` case or its value: `text`, `textarea`, `number`, `email`, `phone`, `url`, `date`, `select`, `checkbox` or `country`), a `placeholder`, a `help` line, a select's `options`, `min` and `max` as strings, and for text a `pattern` with its `pattern_hint`. Only `label` is needed now: `['label' => …, 'required' => …]` alone is still a short text question, as before.
- `$link->customFields` reads every setting back, in that shape: `type` is `"text"` for a link saved before types, and the settings a question does not use are `null`. `$charge->customFields` answers, from the API and in webhooks, carry the question's `type` too, `"text"` for details given when creating the charge or kept before types; `value` stays a string. Both arrays gain keys, so code comparing them whole needs the new ones.
- `VeliraPay\Enums\QuestionType` names the ten types.
- `Asset::BTC_LIGHTNING`, `AddressNetwork::Lightning` and `Charge::$paymentRequest`, with its argument in `Charge`'s constructor, are gone, because VeliraPay no longer offers Bitcoin over Lightning. The API never returned them for anyone, since no account ever had Lightning switched on.

## 0.6.12 - 2026-11-15

- An invoice must name its customer: `invoices->create()` needs `customer_name`, `customer_email` or both, and without either the API refuses it with a `ValidationException` on `customer_name` and creates nothing. A name alone, such as the buyer's username on your site, is enough, so one invoice per order still works as a checkout where the buyer picks the coin. `$invoice->customerName` is `null` for an invoice given only an email, and `$invoice->customerEmail` for one given only a name, which cannot be sent or reminded. The types are unchanged, and the README now shows it.

## 0.6.11 - 2026-11-15

- `invoices->create()` no longer needs `customer_name` or `customer_email`: an invoice that names nobody can be paid by whoever has its link. `send_email` still needs a `customer_email`, or the API refuses it with a `ValidationException` on `customer_email`, and `invoices->send()` does the same for an invoice without one. `$invoice->customerName` and `$invoice->customerEmail` are now `?string`, `null` for such an invoice, where a missing one read as `''` before; code that passes them on as strings may need to allow for that.
- `invoices->create()` takes `expires_at`, when the invoice stops taking new payments, and `success_message`, what the customer is told once they have paid, on the page and in their receipt, in place of the account's own message. A `DateTimeInterface` given as `expires_at` is sent as the same moment in UTC, as for payment links, and a `YYYY-MM-DD` date closes the invoice at 23:59:59 UTC that day. A payment already started can still be finished in its coin; an invoice still unpaid once it has closed, with no payment under way, is voided, with `invoice.voided`, and `invoices->send()` refuses an expired one with a `ConflictException`.
- `$invoice->expiresAt` and `$invoice->successMessage` read them back, from the API and from webhooks. They come last in `Invoice`'s constructor, with null defaults.
- The invoice in `invoice.*` webhooks now carries `overdue`, `documentUrl`, `successUrl` and `cancelUrl` too, as the API returns them, rather than leaving them `null`. They and the new fields stay `null` in a delivery from before VeliraPay sent them.

## 0.6.10 - 2026-11-14

- `$charge->switchedFrom`, an `OriginalQuote` (`asset`, `assetAmount`, `exchangeRate`, `switchedAt`), which the API's answers, the charges events carry and webhooks now send. TRX and USDT on Tron share deposit addresses, and when a charge expired or was canceled with nothing in its own coin while the other arrived, VeliraPay quotes it again in the coin that arrived: `asset`, `assetAmount`, `exchangeRate` and `networkSurcharge` then describe that coin, `fiatAmount` is unchanged, and `switchedFrom` keeps the first quote. The transfer arrives as `charge.late_payment` for you to accept, and `charge.paid` follows in the new coin. A charge switches once at most, and `switchedFrom` is null for every other one, so read the coin from each payload rather than remembering the one a charge was created in. In webhooks its amounts carry all 18 decimal places, like the charge's own.
- `$charge->processingTerms`, a `ProcessingTerms` (`percent`, such as `"1.75"`, and `maxForwardingPercent`, such as `10`), which the API's answers and webhooks have carried since 2026-11-14: the processing fee fixed when the charge was quoted, and the most managed forwarding may cost as a percentage of your share. It is null for charges from before then and for VeliraPay's own billing.
- Both come last in `Charge`'s constructor, with null defaults, and are null in a payload from before VeliraPay sent them.
- `$payout->merchantNetworkReserve`, a `NetworkReserve`, which payouts from the API and in the `payout.sent` and `payout.confirmed` webhooks now carry: what was set aside from your share for the network costs of a payout whose exact cost is unknown when it is sent (ETH and the other EVM chains' own coins, TRX, Lightning routing), and what became of it. `reserved`, `sweepBudget`, `sweepAvailable` and `held` are always amounts; `payoutCost` and `sweepCost` are null until known, and `residual`, what was left unused once every cost was known, is null until then. The residual stays owed to you and is recorded, not sent back automatically. It is null for older charges, Bitcoin-family coins, USDT and USDC forwarders and payouts not yet sent, and comes last in `Payout`'s constructor with a null default.

## 0.6.9 - 2026-11-12

- `$charge->customer->ipCountry`, `ipAsn` and `ipNetwork`, which the API's answers and webhooks now carry, to help spot bots and people hiding behind servers: the country the checkout placed the IP address in (an ISO 3166 two-letter code, or `T1` for Tor; null for a charge created through the API), and the number and owner of the network it belongs to, such as `24940` and `"Hetzner Online GmbH"`. Each is null when it is not known, or in a payload from before VeliraPay sent it. They come last in `Customer`'s constructor, with null defaults.
- A blank idempotency key, `''` or only whitespace, is treated as none: the library makes one up, as it does when none is given, and sends none with retries off. It was sent as given, which the API reads as no key at all, so a write retried after a lost answer could be carried out twice, and one holding a line break threw an `InvalidArgumentException` from Guzzle's PSR-7 messages before anything was sent.

## 0.6.8 - 2026-11-12

- `invoices->create()` takes `success_url` and `cancel_url`, public https:// addresses the invoice's page and its charges' checkout offer the customer a way back to: a button once they have paid, and a link while it is open. `$invoice->successUrl` and `$invoice->cancelUrl` read them back, and are `null` in webhooks, which leave them out.

## 0.6.7 - 2026-11-12

- An answer cut off or timed out after its headers arrived, which Guzzle 8 throws as a `ResponseTransferException` or `ResponseTimeoutException`, is retried like a network error, for reads and for writes carrying an idempotency key, which every write does while retries are on. Before, it was thrown as a `ConnectionException` at once.
- Cloudflare's 520 to 524, its answers when it gets nothing from VeliraPay, are retried like 502, 503 and 504.
- `ConnectionException::$idempotencyKey`: the key a write was sent with, the one the library made up included, so the call can be repeated safely once the API answers again.
- `ConflictException::wasReplayed()`: whether the API answered from an earlier request with the same idempotency key. It is what a retried `apiKeys->create()`, `webhookEndpoints->create()` or `rotateSecret()` gets when its first answer was lost: the write went through, but the key or signing secret it carried is shown once and gone. Their docblocks and the README say how to recover.
- A `DateTimeInterface` given as `created_from`, `created_to` or `expires_at` is sent as the same moment in UTC. It went out with its own offset, which the API read as a time in UTC, so a date outside UTC moved a charge filter, a coupon's expiry or a payment link's by hours. An invoice's `due_at` is still sent as the day it falls on where it is, and the activity log's `from` and `to` now take a `DateTimeInterface` the same way, where the API ignored a full timestamp.
- A float given as an amount, a price, a quantity, a discount or a tolerance is sent as a plain decimal string rounded to 14 significant digits, the way the API has always read a float, whatever `serialize_precision` or the locale is: `0.00005` as `'0.00005'`, and `11 * 1.1` as `'12.1'`, the amount the API took from it before. PHP writes small and large floats with an exponent, as `5.0e-5`, which the API refuses, so a small refund or simulated payment given as a float failed. From 1e14 up, where 14 digits would round off whole units, a float is sent with every digit it takes to read back as itself. Strings and integers are sent as before, and so is `metadata`, whose numbers stay numbers.
- Enums for the rest of the values the API uses: `Currency`, `MemberRole` (with `assignable()`, the four roles an invitation or a role change can give), `AddressNetwork`, `CheckoutAppearance`, `CheckoutLocale`, `WebhookDeliveryStatus`, `PlanName`, `AccountType` and `ActivityAction`. Every parameter that takes one of these values takes its case as well as a string, `payoutAddresses->update()` and `delete()` included, and the docblocks of `webhookEndpoints->create()`, `update()` and `deliveries()` and of `billing->startProPayment()` now admit the `EventType`, `WebhookDeliveryStatus` and `Asset` cases they always took. `charges->create()` still types `currency` as a string. What the API sends back stays a string; `$payoutAddress->addressNetwork()` gives the case, or null for a network newer than the library.
- `members->update()` no longer offers the `member` role in its docblock, which the API has refused since 0.6.5.
- `account->update()` documents every field it takes, in the shape `account->retrieve()` reads, with `null` where a field can be cleared and the enum cases where the API takes one, so editors complete them and static analysis checks their types. It sends what it is given as before. Code that passes it an `array<string, mixed>` may now need that array typed to satisfy PHPStan.
- The rest of the overview, which was only read with `get()`: `$overview->period` (`OverviewPeriod`, its first and last day), `funnel` (`OverviewFunnel`, how the period's attempts to pay ended, with `OverviewFunnelAsset` per coin), `attention` (`OverviewAttention`: `OverviewChargeAmount` short and late payments, `OverviewWaitingPayouts` per coin and failing endpoints), `assets` (`OverviewAsset`), `topPaymentLinks` (`OverviewPaymentLink`), `setup` (`OverviewSetup`), `daily` (`OverviewDay`) and `mode`. Amounts stay strings, days are `DateTimeImmutable` at midnight UTC, and every new constructor parameter comes last with a default.
- A page keeps the meta its answer carried: `$page->meta` as sent, `$page->mode` for the lists that say, the coins on offer and the activity log, and `$page->currencies` on `assets->list()`, every currency prices can be asked in. `ApiResponse::meta()` reads the meta of any answer, such as `api_payout_address_changes` after `payoutAddresses->list()` and the mode after `payouts->summary()`, which keep returning plain arrays.
- `$charge->paymentLinkTitle` and `$charge->invoiceNumber`: the title of a webhook charge's payment link and the number of its invoice, which deliveries carry beside the codes. They are null on the charges the API returns, which carry the codes alone.
- The README covers all sixteen groups of endpoints and the calls it left out (listing, changing and revoking API keys, listing and removing members, listing and canceling invitations, removing a payout address, retrieving a payment link, invoice, coupon or webhook endpoint), the Lightning invoice of a charge, the lowest price of each currency, the base URL option and the exceptions it did not name. Its webhook examples answer test deliveries without fulfilling anything and read `order_id` as something a charge may lack, and it says that BNB Chain, Base, Arbitrum One and Polygon, not only BNB Chain, have no test mode.
- The README's examples read the API key, the request body, the signature header and the customer's IP address and browser as strings, which strict static analysis asks for, and stop when a charge has no `checkoutUrl` rather than redirecting to an empty address. An unset `VELIRAPAY_API_KEY` stops with a message naming it, rather than a `TypeError` under `strict_types`. Its idempotency example keys a charge on one attempt to pay, as `order-1042-attempt-1`, rather than on the order number, which got an expired charge back for a day. It also gives the smaller limits of an account whose owner has not been paid in live mode yet: 30 charges in 30 minutes and 10 emails to customers an hour, and names `successUrl`, `cancelUrl` and `successMessage` among what a charge in a webhook leaves out.

## 0.6.6 - 2026-11-12

- `Asset::BTC_LIGHTNING`, `Asset::ETH_BASE`, `Asset::ETH_ARBITRUM` and `Asset::POL`, which the API defines. A coin in the enum is not necessarily on offer: `assets->list()` and `$account->acceptedAssets` say which can be paid right now.
- `$charge->networkSurcharge` and `$supportedAsset->networkSurcharge`: what a coin such as USDT on Tron asks the customer for on top of the price, for the network, which VeliraPay keeps. A charge counts it in `assetAmount`. It is null for a coin without one.
- `$charge->paymentRequest`: the Lightning invoice (BOLT11) of a charge in `BTC_LIGHTNING`, whose `depositAddress` is then the invoice's payment hash, and null for every other coin.
- `$overview->volumeChangePercent`, `sentVolume` and `conversionRatePercent`: how the volume changed against the 30 days before, what the payouts confirmed in the period came to, and the share of the period's paid, expired and canceled charges that were paid. Each percentage is null when there is nothing to compare.
- The README and the docblocks of `charges->accept()` and `recordRefund()` cover late payments on underpaid charges: a top-up after the rate lock ended arrives as `charge.late_payment` once it confirms and waits to be accepted, `accept()` answers 409 while a payment to an underpaid charge is still confirming, and a refund needs the charge accepted first and never includes the network surcharge.

## 0.6.5 - 2026-11-09

- The `member` role is gone: the API refuses it with a 422, and the people who had it are `finance` now, which may do everything it could. `role` stays a string, so nothing breaks.
- `Asset::USDT_POLYGON`, `Asset::USDT_ARBITRUM` and `Asset::USDC_ARBITRUM`, for the stablecoins VeliraPay switches on chain by chain: `USDC_BASE`, `USDT_POLYGON` and `USDC_POLYGON` are on offer since 2026-11-09, and Arbitrum One's coins follow when it is switched on. `$supportedAsset->asset()` stays null for a coin a version does not know, so older versions keep working.

## 0.6.4 - 2026-11-08

- `webhookEndpoints->retrieveDelivery()` reads one delivery with `$delivery->attemptLog`, every attempt to send it, the latest first, as `WebhookDeliveryAttempt` objects: the URL and headers sent, the endpoint's status, headers and the first 2,000 characters of its answer, how long it took and the error. `$delivery->payload` is the JSON body it carried, or null for a key without `events:read`. Listed deliveries leave both out, as before.
- Members and invitations can have the new `finance`, `support` and `viewer` roles beside `owner`, `admin` and `member`; `role` stays a string, so nothing breaks.

## 0.6.3 - 2026-11-07

- An `ApiKeyPermission` enum of every permission an API key can have, which `apiKeys->create()` and `update()` take as well as strings.
- `$endpoint->previousSecretExpiresAt` on the answer to `webhookEndpoints->rotateSecret()`: until when the secret it replaced still signs deliveries.
- `activity->list()` and `iterator()` document the `network` filter, which leaves out what belongs to no mode.
- The README and `$account->business` say that the API only sends the account's business details to a key with the sensitive `account:write` permission. For any other key every business field is `null`, and `$account->get('business')` is `null` too; earlier versions read it the same way, so nothing breaks.
- The README says that adding an endpoint, giving one a new `url`, `verify()`, `test()` and `retryDelivery()` share a limit of 10 a minute per key, and that `assets->list()` returns a single page rather than a plain array.

## 0.6.2 - 2026-11-06

- `$account->checkout['default_coin']`: the coin the checkout starts on, or null when the merchant has not picked one (the checkout then starts on Litecoin where it is on offer).

## 0.6.1 - 2026-11-06

- Account resources expose the current checkout, invoice and payment settings, dark logo and legal links.
- Negative webhook signature tolerances are rejected instead of silently disabling replay protection.
- Corrected the guidance for secret-bearing idempotent responses, charge email validation and unpaged lists.

## 0.6.0 - 2026-11-06

- `$velirapay->account->update()` and `updatePaymentSettings()`, and the plan on every account: `$account->plan`, `feePercent`, `proEndsAt` and `isPro()`.
- `$velirapay->overview->retrieve()`, `$velirapay->activity->list()` and `iterator()`, and `$velirapay->payoutAddresses`: `list()`, `update()` and `delete()`, as `Overview`, `Activity` and `PayoutAddress` objects.
- `$velirapay->webhookEndpoints`: `retrieve()`, `create()`, `update()`, `delete()`, `verify()`, `test()`, `rotateSecret()`, `deliveries()` and `retryDelivery()`. `$endpoint->secret` carries the signing secret in the answers that add or rotate it, and `$endpoint->verificationError` says why one did not answer the challenge. Deliveries are `WebhookDelivery` objects.
- `$velirapay->apiKeys`: `list()`, `iterator()`, `create()`, `update()` and `revoke()`, as `ApiKey` objects; `$apiKey->key` is only in the answer that creates it.
- `$velirapay->members` (`list()`, `iterator()`, `update()`, `remove()`) and `$velirapay->invitations` (`list()`, `iterator()`, `create()`, `cancel()`), as `Member` and `Invitation` objects.
- `$velirapay->billing->startProPayment()` for a month of Pro in crypto, as a `ProPayment`.
- Most of these need a permission ticked on a restricted key; the README says which.

## 0.5.0 - 2026-11-03

- `Asset::TRX`, for payments on Tron.
- `EventType::PayoutSent` and `EventType::PayoutConfirmed` for the `payout.sent` and `payout.confirmed` webhooks, and `$event->payout` with the payout they are about.

## 0.4.0 - 2026-11-03

- `$velirapay->assets->list()` for the coins on offer and the lowest price each can be charged at, as `SupportedAsset` objects.
- `$velirapay->payouts`: `list()`, `iterator()`, `retrieve()` by the charge's id and `summary()`, for what became of each paid charge, as `Payout` and `PayoutSummary` objects, with a `PayoutStatus` enum.
- `$velirapay->webhookEndpoints->list()` to see whether an endpoint can receive deliveries, as `WebhookEndpoint` objects.
- `$velirapay->charges->send()`, `accept()` and `simulate()`: email a pending charge to its customer, accept an underpaid charge or a late payment as paid, and pay a test charge without coins.
- `charges->create()` also takes `custom_fields`, `success_url`, `cancel_url`, `success_message` and `send_email`, and `$charge->successUrl`, `cancelUrl` and `successMessage` read them back.
- New filters on `list()` and `iterator()`: `asset`, `search`, `created_from` and `created_to` for charges, `search` and `overdue` for invoices, `status` and `search` for payment links, and `search` for coupons.
- `Asset::BNB` and `Asset::USDC_BSC`, for payments on BNB Chain.
- The README starts from the recommended way to charge a customer: a charge, with what you already know about them, rather than a payment link per customer.
- `$event->isVerification()`, `$event->challenge()` and `$event->challengeResponse()` for the `webhook.verification` challenge (`Webhook::VERIFICATION_EVENT`) VeliraPay now sends an endpoint when it is added or its URL changes. The endpoint receives nothing else until it answers with the challenge.
- The README covers the challenge, HTTPS-only endpoints, and the second `v1` signature deliveries carry for a day after the signing secret is rotated.

## 0.3.0 - 2026-10-15

- Coupons: `$velirapay->coupons` creates, retrieves, updates, lists and deletes them, as `Coupon` objects.
- A `coupon` parameter to apply one when you create a charge, and `$charge->coupon` and `$charge->discountAmount` on every charge, webhooks included.
- The README covers the limits the API now enforces: 300 charges per account and mode in 30 minutes, and 100 emails to customers an hour, shared with the other accounts of the same owner. Past either, a `RateLimitException` says how long to wait.

## 0.2.0 - 2026-10-07

- The account's support phone number (`$account->supportPhone`) and business details (`$account->business`): the kind of entity, legal name, registration number, tax id, address, industry, product description, expected monthly volume and phone number, with `BusinessType`, `Industry` and `MonthlyVolume` enums. A value the API adds later reads as `null` instead of failing, and `get()` still returns it.
- An `Asset` enum of every coin the API knows, which `asset` and `accepted_assets` take as well as strings.
- A write that runs into an earlier one still being processed under the same idempotency key now waits for it and is tried again, instead of throwing a `ConflictException`.
- A `maxRetryAfter` option for the longest `Retry-After` that is waited out before trying again, 10 seconds as before. A longer one is still thrown straight away, and `retryAfter()` now works on every API exception, not only `RateLimitException`.
- An empty id throws an `InvalidArgumentException`, instead of requesting `/v1/charges/` or `/v1/charges//cancel`.
- An API key that does not start with `vp_live_` or `vp_test_` is refused when the client is created, rather than by the API on the first request.
- `$transaction->requiredConfirmations` is always an integer.
- The README's webhook guidance is corrected: the full retry schedule, skipping duplicates by `eventId`, what deliveries leave out, and keeping the webhook route out of CSRF protection on Laravel 13.
- PHP 8.2 or later is required.

## 0.1.1 - 2026-09-26

- The customer's details on every charge (`$charge->customer`), including the IP address and browser a checkout was started from, and a `customer` parameter to pass them when you create a charge.
- The transfer a `charge.payment_detected` or `charge.late_payment` delivery is about, as `$event->transaction`.

## 0.1.0 - 2026-09-24

First release.

- A client for every endpoint of the v1 API: account, charges, payment links, invoices and events.
- Typed resources, with every attribute the API sends kept and readable.
- Pages and an auto-paging iterator for lists.
- Automatic retries of network errors, rate limits and outages, with idempotency keys so a retried write is never carried out twice.
- An exception for each kind of API error.
- Webhook signature verification and parsing, for plain PHP and PSR-7 requests.
