> **Beta:** this repo is considered beta and should not be used in production.

# silverstripe-restful-framework

Silverstripe 6 headless RESTful API foundations for apps: JSON controllers, token auth with two-factor, offline-first sync, files, queued jobs and transactional mail. One project per app requires this module and adds its own models and controllers.

Optional modules that build on it:

- `bradtipper/silverstripe-service-desk`: tickets, contact and feedback, CMS admin, public support portal.
- `bradtipper/silverstripe-revenuecat`: RevenueCat webhook, subscription events and emails.
- `bradtipper/silverstripe-openapi-export`: the OpenAPI builder (a dependency of this module).
- `bradtipper/silverstripe-dashboard-framework`: the CMS Dashboard screen and cards (a dependency of this module).
- `bradtipper/silverstripe-cloudflare-page-cache`: full-page cache with Cloudflare purge.
- `bradtipper/silverstripe-login-screens`: brand the Silverstripe login pages from YAML.

## Install

```sh
composer config repositories.dashboard-framework vcs https://github.com/brad-tipper/silverstripe-dashboard-framework.git
composer require bradtipper/silverstripe-restful-framework
```

## What is in it

- `Api/`: `ApiController` (JSON in and out, problem+json errors, method and path routing), `Input` validation, CORS middleware, health.
- `Auth/`: opaque access and rotating refresh tokens, sign up and in, password reset, magic link, email confirmation, TOTP two-factor, profile.
- `Account/`: data export, 30-day account deletion, device push tokens.
- `Installs/`: the app version on each device (`PUT /api/v1/app-installs`, sent by the client's `./installs`), a Devices tab under Security, Users and the `AppVersionsCard` dashboard card. To show the card, list it under the dashboard's cards: `appVersions: { class: BradTipper\RestfulFramework\Installs\AppVersionsCard, sort: 30 }`.
- `Sync/`: `SyncedExtension` (UUID ids, soft delete, immutable owner) and `SyncController` (delta fetch, idempotent PUT) for offline-first entities.
- `Files/`: `FileStore` (private storage under the owner's UUID, signed URLs), `UploadsController`, `FilesController`. Subclass the uploads controller to control who may upload what.
- `Plan/`: `PlanLimits` base class: per-tier limits from YAML plus an owned-row counter. Each app subclasses it.
- `Notify/`: notifications. `Notifier::send()` saves an in-app notification and pushes the same message through Expo to the person's devices. Includes the panel endpoints, CMS announcements, push receipts and 90-day pruning.
- `Jobs/`: `RecurringJob`, `Scheduler` (self-requeueing scheduled jobs) and `SendEmailJob`, on top of symbiote/queuedjobs.
- `Admin/`: the per-user tabs under Security, Users.
- `Dashboard/`: user cards for the dashboard (`NewUsersCard`, `ActiveUsersCard`) and `AppUsers`, the query for app users.
- `Support/`: mailer, email templates (`BrandedEmails` puts every outgoing email in the one branded layout, whoever sends it), rate limiter, TOTP, Turnstile, secrets.
- `OpenApi/CommonSchemas`: the shared schemas for the export.

Opt-in controllers (`Files\UploadsController`, `Files\FilesController`) are routed in the app's own YAML. Only routed controllers appear in the OpenAPI document.

## Configure

Everything an app sets lives in `BradTipper\RestfulFramework\AppConfig`, in the project's `app/_config/app.yml`. Use `Only: environment` fragments for per-environment values, and keep secrets in a `live` fragment.

```yaml
---
Name: myapp-config
---
BradTipper\RestfulFramework\AppConfig:
  name: MyApp                              # emails and the authenticator entry
  public_url: 'https://myapp.example'      # this API's origin (openapi.json, redirects)
  web_url: 'https://use.myapp.example'     # the web app; default target of emailed links
  redirect_origins:                        # allowed `redirectUrl` origins
    - 'https://use.myapp.example'
  redirect_schemes:                        # native deep-link schemes
    - myapp
  cors_origins:                            # empty means any origin (tokens are bearer, not cookies)
    - 'https://use.myapp.example'
  mail_from_address: 'no-reply@myapp.example'
  mail_from_name: MyApp
  support_email: 'support@myapp.example'   # replies and "contact us"; empty falls back to the sender
  brand_color: '#2f4c63'                   # email buttons and headings
  brand_color_text: '#ffffff'
  brand_logo_url: 'https://myapp.example/brand/apple-touch-icon.png'
  subscription_path: '/subscription'       # web app screens linked from emails
  tickets_path: '/support'
---
Name: myapp-config-dev
Only:
  environment: dev
---
BradTipper\RestfulFramework\AppConfig:
  public_url: 'https://myapp-api.ddev.site'
  web_url: 'http://localhost:8081'
  rate_limit_multiplier: 50                # tests sign in repeatedly
---
Name: myapp-secrets-live
Only:
  environment: live
---
BradTipper\RestfulFramework\AppConfig:
  app_key: '...'                           # base64 key for encrypting secrets
  smtp_password: '...'                     # your app/_config.php builds MAILER_DSN from it
```

Turnstile is configured in `AppConfig` (yml, live values in the `live` fragment). The same-named upper-case environment variable is the fallback, which is how DDEV sets Cloudflare's test values.

| Key | Meaning |
| --- | --- |
| `turnstile_secret_key` | The widget's secret. Without it every check fails. Locally use Cloudflare's test secret `1x0000000000000000000000000000000AA`. |
| `turnstile_hostnames` | Optional, comma separated: the web app's hostnames. Sign-in, sign-up and password/forgot then refuse tokens solved elsewhere. |
| `native_app_key` | Optional: a request whose `X-App-Key` header matches skips the check on those three endpoints. |

Member's `ComplimentaryPro` checkbox (CMS, administrators only) makes `isPro()` true whatever the subscription says. Always gate on `isPro()`.

Other keys: `rate_limit_multiplier` and `e2e_seed_secret` (automated tests only, never in live), `privacy_url`, `turnstile_site_key`, and the RevenueCat keys documented in `silverstripe-revenuecat`.

Sessions, password rules and the account deletion grace period have defaults in `_config/restful-framework.yml` and are overridden the same way:

```yaml
BradTipper\RestfulFramework\Auth\SessionService:
  access_ttl: 3600                         # seconds
  refresh_ttl: 5184000
  require_email_confirmation: true
BradTipper\RestfulFramework\Account\AccountController:
  deletion_grace_days: 30
SilverStripe\Security\Member:
  lock_out_after_incorrect_logins: 10
  lock_out_delay_mins: 15
```

Route opt-in controllers:

```yaml
SilverStripe\Control\Director:
  rules:
    'api/v1/uploads//$Action': BradTipper\RestfulFramework\Files\UploadsController
    'api/v1/files//$ID/$OtherID': BradTipper\RestfulFramework\Files\FilesController
```

Make your own model sync (UUID, soft delete, owner):

```yaml
App\Model\Note:
  extensions:
    - BradTipper\RestfulFramework\Sync\SyncedExtension
```

Schedule your own recurring job (a `RecurringJob` subclass):

```yaml
BradTipper\RestfulFramework\Jobs\Scheduler:
  jobs:
    - App\Jobs\SendDigestJob
```

## Notifications

```php
use BradTipper\RestfulFramework\Notify\Notifier;

Notifier::send($member, 'report_ready', 'Your report is ready', 'Open it in the app.', '/reports', "report:{$id}");
```

The in-app notification is always saved. A push goes out only if the person has registered a device (`PUT /api/v1/device-push-tokens`; `DELETE` turns it off), and only in `live` unless `AppConfig: push_outside_live: true`. The fifth argument is an in-app path; the last stops the same thing being sent twice. Set `expo_access_token` (a secret) if the Expo project has enhanced push security on.

To message many users, use **Notifications** in the CMS. Announcements, push receipts and pruning run on the job queue, so the server needs `sake tasks:ProcessJobQueueTask` on cron.

Mail: set `MAILER_DSN` (a real environment variable, or `Environment::setEnv()` in the project's `app/_config.php`). There is no module-level transport config.

## User activity and dashboard cards

Registration is `Member.Created`. The framework also records, on each user:

- `LastLoginAt`: the last time they signed in (including sign-up, magic link, two-factor and email confirmation). Token refreshes do not count.
- `LastActiveAt`: the last time they signed in, refreshed a session or made a signed-in request, written at most every 5 minutes (`ActivityTracker.active_interval`).

Both show under Security, Users, and in the account data export. Only the latest time is kept, not a history.

Two cards are ready to add to the dashboard. Each counts the last 7 days and leaves out CMS accounts (members of any security group):

```yaml
BradTipper\DashboardFramework\DashboardAdmin:
  cards:
    newUsers:
      class: BradTipper\RestfulFramework\Dashboard\NewUsersCard
      sort: 10
    activeUsers:
      class: BradTipper\RestfulFramework\Dashboard\ActiveUsersCard
      sort: 20
```

For your own user counts, start from `Dashboard\AppUsers::all()`.

## Maintenance mode

Switched on in the CMS (Settings, Maintenance; see `silverstripe-maintenance-mode`). The API then:

- answers `GET /api/v1/maintenance` (public; send the access token if there is one: an expired or revoked token gets a `401`, so the app refreshes and asks again) with `active`, `blocked` (does it apply to this caller), `mode`, `messageHtml`, `messageText`, `pageTitle`, `pageUrl`, `startsAt` and `endsAt`;
- refuses sign-up and sign-in with `503` and code `maintenance`. Sign-in is refused whenever the audience covers people who are signed out (everyone, signed-out) or would cover them once in (signed-in, everyone except administrators), so nobody gets in while it lasts; administrators are let in under "everyone except administrators", so the sign-in screen stays open for that audience and the sign-in itself decides. Signed-in sessions keep working; the app shows them the notice.

The CMS can ask for a notice bar (right for the website), but the apps always want a full screen, so the API reports `fullscreen` whatever the CMS says:

```yaml
BradTipper\RestfulFramework\AppConfig:
  maintenance_mode: fullscreen   # or notice-bar; an empty string passes the CMS choice through
```

## Extension points

Other modules (and your project) hook the Member and account flows:

- `Member::updateCMSFields`: add tabs to Security, Users.
- `Member::updateAccountExport(array &$data)`: add data to the account export.
- `Member::onAccountDeletion()`: clean up before an account is deleted. An exception keeps the account queued for the next run.

## OpenAPI

```sh
vendor/bin/sake tasks:openapi-export --output=openapi.json --title="MyApp API"
```

Each routed controller describes itself with a static `describe(Spec $spec)`; see `silverstripe-openapi-export`.
