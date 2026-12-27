# Toko Tani

Toko Tani is an agricultural marketplace for Indonesian buyers, sellers, distribution partners (*mitra*), affiliates and administrators. A buyer can place one checkout across several sellers. Each resulting order has its own stock changes, payment state and fulfillment history.

**Local demo.** All payment flows use simulated balances or manual verification. Use synthetic data only. Never submit real transfers, financial records or identity documents.

[Checkout service](app/Services/CheckoutSplitService.php) · [Settlement tests](tests/Feature/SettlementAcidTest.php) · [Local setup](#local-setup) · [Verification](#verification)

## Follow an order

A cart containing vegetables from two sellers becomes at least two orders. Even items from one seller are separated when they come from different order sources. This keeps settlement rules for partner sales separate from direct farmer sales.

```mermaid
flowchart TD
    A[Cart or buy now] --> B[Resolve items and lock stock]
    B --> C[Group by seller and order source]
    C --> D[Create one order per group]
    D --> E[Wallet simulation]
    D --> F[Manual transfer verification]
    E --> G[Payment and fulfillment states]
    F --> G
    G --> H[Eligible completed partner order]
    H --> I[Settlement snapshot and wallet entries]
    G --> J[Dispute and refund review]
```

| Engineering question | Implementation | Example test |
| --- | --- | --- |
| Can a buyer spend funds reserved for a withdrawal? | [Checkout and stock updates](app/Services/CheckoutSplitService.php) | [Wallet checkout](tests/Feature/CheckoutWalletAcidTest.php) |
| What happens if settlement runs twice? | [Settlement snapshots](app/Services/SettlementService.php) and [wallet ledger](app/Services/WalletLedgerService.php) | [Settlement retries and reconciliation](tests/Feature/SettlementAcidTest.php) |
| How are disputed payments reversed? | [Refund service](app/Services/RefundService.php) | [Dispute and refund flow](tests/Feature/Admin/AdminDisputeRefundFlowTest.php) |
| Which roles can reach each endpoint? | [API route groups](routes/api.php) | [Role access matrix](tests/Feature/Api/RoleAccessMatrixApiTest.php) |

The web interface uses Laravel 12, Blade, Livewire, Alpine.js and Vite 8. PostgreSQL stores orders, inventory, wallet entries and weather snapshots. Other modules cover [procurement stock reservations](app/Services/Procurement/ProcurementStockReservationService.php), [weather aggregation](app/Services/Weather/WeatherAggregatorService.php) and [rule-based recommendations](app/Services/Recommendation/RuleBasedRecommendationService.php).

## Local setup

Use PHP 8.3 with Composer 2, PostgreSQL, Node.js 22.12 or later and npm. The PowerShell commands assume a fresh clone. Enable PDO PostgreSQL, GD, mbstring, fileinfo, OpenSSL, cURL and the standard PHP XML extensions.

1. Create an empty development database named `toko_tani` and a separate disposable test database named `marketplace_pertanian_testing`. Use a local account with access only to the intended database for each environment.
2. On a fresh checkout, create the environment files. Keep any existing local files.

   ```powershell
   Copy-Item -LiteralPath .env.example -Destination .env
   Copy-Item -LiteralPath .env.testing.example -Destination .env.testing
   ```

3. Set the connection details in each file. Keep all keys, passwords, uploads and payment evidence outside Git. Use a local database exclusively for demo data. Set `OPENWEATHER_API_KEY` when running live weather features. Google sign-in uses `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and the callback at `/auth/google/callback`.
4. Install the locked dependencies and initialize the local demo.

   ```powershell
   composer install
   php artisan key:generate
   php artisan key:generate --env=testing
   php artisan migrate --seed
   php artisan storage:link
   npm ci --include=dev --ignore-scripts
   npm run build
   php artisan serve --host=127.0.0.1 --port=8000
   ```

Open [the local marketplace](http://127.0.0.1:8000). The seeders create demo users and import region data from [local CSV files](database/seeders/data). The local login page can provision demo accounts. Account provisioning and the demo user seeders are restricted to the local and testing environments. See the [isolation tests](tests/Feature/DemoUserIsolationTest.php). Keep the app on loopback and use fictional payment details. The [role simulator](app/Console/Commands/RoleAutomationCycleCommand.php) can create activity and transactions, so leave it disabled when examining a specific test case.

## Verification

The tests can recreate tables. Confirm that `.env.testing`, `phpunit.xml` and any exported database variables all point to a disposable test server or database before running them. The testing environment substitutes an OpenWeather client.

```powershell
php artisan config:clear
php vendor/bin/phpunit --filter SettlementAcidTest
php vendor/bin/phpunit
php vendor/bin/pint --test app bootstrap/app.php config database routes tests
php artisan route:list
php artisan schedule:list
composer audit --locked
npm audit --include=dev
```

## Try a failure case

Run the [wallet checkout tests](tests/Feature/CheckoutWalletAcidTest.php) to see why available balance can be smaller than the ledger balance. Then run the [settlement tests](tests/Feature/SettlementAcidTest.php). They check that retrying an order does not pay the seller twice and that an incomplete wallet ledger can be reconciled from a settlement snapshot.

## Future work

- Add concurrent checkout tests with independent database connections competing for the last unit of stock.
- Document the review process for simulated transfer evidence using synthetic examples.
