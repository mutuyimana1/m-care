# M-CARE mobile app

M-CARE is the Expo / React Native client for the M-CARE web application's shared
MySQL/MariaDB data.

## Run with the web application's accounts

Sign-in and every server-backed mobile read/write use `../mobile_auth_api.php`.
That PHP API uses the same database configuration as the web application via
`inc/connect.php`; the app never connects directly to MySQL. Sign-in checks
`tbl_users`, and the API stores a hashed mobile session token in
`mcare_mobile_sessions`. Maternal profiles, pregnancy and ANC records, symptom
reports, education, nutrition check-ins, messages, notifications, referrals,
and clinical updates are read from or written to the web application's tables.
Role 5 opens the mother area, role 3 the CHW area, and roles 1, 2, and 4 the
clinician area. User accounts and maternal-profile links are provisioned by
authorized staff in the web application; mobile sign-up does not create a
separate account. Temporary passwords must be changed in the web portal first.

Apply `../migrations/024_mysql_mobile_login_sessions.sql` before enabling sign-in. Start the web
application's Apache/PHP and MySQL/MariaDB services, then copy `.env.example` to `.env` and set
`EXPO_PUBLIC_AUTH_API_URL` to the reachable URL of `mobile_auth_api.php`. Use
`http://10.0.2.2/care11/mobile_auth_api.php` for the Android emulator when the
web server runs on the same host. For a physical phone, use the computer's LAN
IP or DNS name instead of `localhost`, and ensure the phone and computer can
reach each other. For Expo web, configure `MCARE_MOBILE_ALLOWED_ORIGIN` on the
PHP server to the exact web origin. Use HTTPS for deployed environments.

```bash
npm install
npm run android
```

All screens are backed by the same API. The older `backend/` prototype has a
separate schema and demo data; it is not used by this app and must not be used
for real M-CARE accounts or health records.

## Implemented prototype flows

- Mother: pregnancy overview, reminders, profile, education, symptom reporting, nutrition check-ins,
  care-team messages, and report/referral follow-up.
- CHW: assigned maternal records, symptom alerts, referral tracking, and care updates.
- Clinician: patient lookup, maternal registration, patient records, alerts, and follow-up.
- Registration: personal information and consent, pregnancy confirmation, obstetric and medical
  history, measurements, laboratory results, completeness summary, and clinician approval.

Records are always fetched from the server; the app does not queue writes offline. Facility scope,
mother assignment, role permissions, and consent checks are enforced by the PHP API.

## Development

Run lint and type-check:

```bash
npx expo lint
npx tsc --noEmit
```
