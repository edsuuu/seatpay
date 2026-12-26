# seatpay

QR code tab with payment at the table, for bars and restaurants. The table reads the QR, sees the menu, orders, follows each item and pays from the phone, with nothing to install. Each item carries the initial of whoever ordered it, and each person pays their own stub, an equal share or the whole table.

[Versão em português](README.md) (the complete one) · [MIT](LICENSE) license

> **Payments are simulated.** No money is charged or received. With `APP_ENV=production` the application refuses to boot unless `SEATPAY_DEMO=true` is set. It is meant for demonstration and study.

The interface is in Brazilian Portuguese; the code is in English. One installation serves one house.

## Install

You need PHP 8.4 (with `intl` and `pdo_sqlite`), Composer 2 and Node 24.

```bash
git clone https://github.com/edsuuu/seatpay.git
cd seatpay
composer setup
php artisan seatpay:demo --night
php artisan serve --port=4360
```

Open `http://127.0.0.1:4360/entrar` and sign in as `garcom@seatpay.test` (waiter), `cozinha@seatpay.test` (kitchen), `bar@seatpay.test` (bar), `caixa@seatpay.test` (cashier) or `gerente@seatpay.test` (manager). The sample password is `boteco-de-teste`. The demo command prints the code and the address of one open table.

## Behind a proxy

Set `TRUSTED_PROXIES` to the proxy addresses, comma separated. Without it every guest shares the proxy address, and so does the limit of wrong table codes.

## What was tested

Results of GitHub Actions run [51930797254](https://github.com/edsuuu/seatpay/actions/runs/51930797254), on Linux:

- Full suite: passed on SQLite. On PostgreSQL 18 it passed only on the author's machine, with `composer race:pg`. Not tested on MySQL.
- Race with 40 processes and database constraints: passed on SQLite, PostgreSQL 18 and MySQL 8.4.
- Screens in Chromium, Firefox and WebKit, 320 to 1920 px, both themes: passed.
- Real phones, Safari on iPhone, screen readers and paper printing: not tested.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) and [docs/first-tasks.md](docs/first-tasks.md). Report vulnerabilities as described in [SECURITY.md](SECURITY.md).
