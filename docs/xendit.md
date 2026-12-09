# Xendit & FlowPlay Integration Notes

Operational notes for payment callbacks and order sync.

- **Callback URL**: Set "Invoices paid" in the Xendit dashboard to `https://<domain>/xendit/callback`.
- **Required env**: `XENDIT_SECRET_KEY` and `XENDIT_CALLBACK_TOKEN`.
- **Local testing**: Use a tunnel (e.g. ngrok) or rely on the status check on the success page. The Xendit dashboard "Test" button sends a fake `external_id`, so a `404 Order not found` response is expected.
- **FlowPlay relay**: Invoices with `external_id` prefix `sub_` are relayed to `XENDIT_FLOWPLAY_CALLBACK_URL` (empty = disabled; must be the final `https://` URL because redirects are not followed). An upstream 3xx/5xx or connection error returns `502` so Xendit retries. The Xendit account and callback token are shared with FlowPlay.
- **Scheduler fallback**: Production needs the Laravel scheduler cron (`* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`) for `orders:sync-pending`; the Xendit callback remains the primary path.
