# Tour Master Facebook Conversions API

This plugin integrates **Tour Master** with the **Official Facebook Pixel** plugin to send Server-Side Events (Conversions API) reliably. It captures standard booking and engagement actions and processes them asynchronously via WordPress Cron to ensure high performance and reliability.

## Features
- **Purchase Tracking**: Fires a `Purchase` event when a booking is completed via Tour Master.
- **Lead Tracking**: Fires a `Lead` event when a customer submits an enquiry form.
- **CompleteRegistration**: Fires a `CompleteRegistration` event when a new user registers an account.
- **InitiateCheckout**: Fires an `InitiateCheckout` event when a customer lands on the payment page.
- **Asynchronous Processing**: Prevents checkout slowdowns by storing events in a database queue and dispatching them in the background.
- **Smart Retries**: Failed events are automatically retried up to 5 times using an exponential back-off strategy.

## Requirements
To use this plugin, you must have the following installed and activated:
- **WordPress 5.0+**
- **Tour Master** (Booking System)
- **Official Facebook Pixel** (by Facebook)

## Installation
1. Download or clone this repository into your WordPress `wp-content/plugins/` directory.
2. The folder name should be `facebook-tourmaster-conversions-api`.
3. Go to your WordPress Admin Dashboard -> **Plugins**.
4. Find **Tour Master Facebook Conversions API** in the list and click **Activate**.
   *Note: Upon activation, the plugin automatically creates the necessary database tables (`wp_tourmaster_fb_events`) and schedules the Cron jobs.*

## Configuration
No manual configuration is required in this plugin! 
Just ensure your **Official Facebook Pixel** plugin is fully set up, connected to your Meta Business Manager, and has a valid Access Token configured for Server-Side tracking. This plugin utilizes the Facebook Pixel SDK built into the official plugin to route the events.

## How it works
1. **Event Capture**: When a customer performs an action (e.g., submits an enquiry or completes a payment), the plugin intercepts the data using Tour Master's native hooks.
2. **Database Queue**: Instead of pausing the user's page load to talk to Facebook's servers, the event payload is serialized and inserted into a custom database table (`wp_tourmaster_fb_events`) with a status of `new`.
3. **Cron Processing**: A WordPress Cron job runs every 5 hours. It fetches batches of `new` and `failed` events and dispatches them to the Facebook Conversions API.
4. **Resiliency**: If Facebook's API is down or rejects the event, the plugin increments an `attempts` counter and schedules a retry using an increasing delay (1 hour for the first failure, 2 hours for the second, etc.).

## Testing
To test the integration:
1. Ensure your Facebook Pixel extension is active in your browser.
2. Trigger an event on your site (e.g., load the checkout page to trigger `InitiateCheckout` or submit an enquiry for `Lead`).
3. Check your database: The event should immediately appear in the `wp_tourmaster_fb_events` table with a `new` status.
4. You can manually trigger the WordPress Cron hook (`tourmaster_fb_send_events_cron`) using a tool like WP Crontrol to process the queue immediately.
5. Check your **Facebook Events Manager** under the **Test Events** tab to confirm the server payload was received.

## Security
If you discover a security issue with this integration, please report it privately rather than opening a public issue.

## Support This Project
If this plugin saved you time, consider supporting its development:

[![Donate with PayPal](https://img.shields.io/badge/Donate-PayPal-00457C?logo=paypal&logoColor=white)](https://www.paypal.com/ncp/payment/3QDJ6XAUCU4NN)

Every bit helps keep this integration maintained and up to date with TourMaster and Facebook Conversions API changes.

## License
This plugin is open-sourced software licensed under the [MIT license](LICENSE).
