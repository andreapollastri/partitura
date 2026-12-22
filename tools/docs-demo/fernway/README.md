# Fernway

Class bookings for independent fitness studios: a timetable members book from in two taps,
a waitlist that fills itself, and class packs paid by card.

Symfony 8.2 · Twig and Live Components · PostgreSQL in production, SQLite locally · Stripe Checkout.

```bash
composer install
php bin/console doctrine:migrations:migrate
symfony serve -d && symfony console messenger:consume async waitlist scheduler_default scheduler_maintenance
composer test
```

The product lives in `.partitura/`: the PRD, the backlog, the plans, the mockups. Open `/partitura` on the local server.
