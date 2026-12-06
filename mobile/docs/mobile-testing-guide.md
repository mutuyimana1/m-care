# Mobile Testing & Expo Go Guide

This guide explains how to run and test the M-CARE client on iOS, Android, and
the web. Mobile app requests use the same MySQL/MariaDB database as the website
through `mobile_auth_api.php`; there is no separate mobile test account store.

---

## 1. Quick Access Summary

| Platform | Access Method | Target URL / Command |
| :--- | :--- | :--- |
| **iPhone (iOS)** | Expo Go / iOS Camera | Scan the QR code printed by Expo |
| **Android** | Expo Go app | Scan the QR code printed by Expo |
| **Web Browser** | Direct URL | [http://localhost:8081](http://localhost:8081) |
| **Web Mobile Emulation** | Chrome / Edge DevTools | Press `F12` -> `Ctrl+Shift+M` -> Select **iPhone 14** or **Pixel 7** |

> [!NOTE]
> Start Expo from the `mobile/` directory. The Expo development server serves
> the native app and web client; the PHP API and MySQL/MariaDB server must also
> be reachable from the device.

From the repository root, start the app with:

```bash
cd mobile
npm install
npm start
```

---

## 2. Testing on Physical Mobile Devices

### A. Apple iPhone (iOS)
1. **Network Check:** Ensure your iPhone can reach the computer hosting the PHP API.
2. **Open Camera:** Open your iPhone's built-in **Camera** app.
3. **Scan Code:** Point your camera at the QR code below.
4. **Launch:** Tap the prompt to open the project in Expo Go. If it does not
   appear, enter the Expo URL shown by the development server.

### B. Android Phone
1. **Network Check:** Ensure your Android device is on the same local Wi-Fi.
2. **Open Expo Go:** Launch the **Expo Go** app.
3. **Scan or Enter:** Tap **"Scan QR code"** and aim at the QR code printed by
   Expo, or enter the Expo URL shown by the development server.

---

## 3. Connect to the shared website database

1. Apply `../../migrations/024_mysql_mobile_login_sessions.sql` to the same
   MySQL/MariaDB database used by the web application.
2. Copy `../.env.example` to `../.env` and set
   `EXPO_PUBLIC_AUTH_API_URL` to a URL reachable from the test device. Use the
   computer's LAN address for a physical device; `localhost` refers to the
   device itself. For the Android emulator, use `10.0.2.2` to reach the host.
3. For Expo web, set `MCARE_MOBILE_ALLOWED_ORIGIN` on the PHP server to the
   exact web origin.
4. Sign in with an active website account for a supported role. Accounts are
   managed and linked to maternal profiles by authorized staff. Do not use the
   obsolete `../backend` demo database for real accounts or records.

---

## 5. Mobile UX Checklist Verified
- [x] SF Symbols on iOS navigation bar (`house`, `leaf`, `cross.case`, `doc.text`, `person`).
- [x] Material Icons on Android navigation bar (`home`, `nutrition`, `medical_services`, `description`, `person`).
- [x] Parent landing screen fitted to viewport without unneeded scrolling.
- [x] Voice feature removed completely from inputs, headers, and care guides.
- [x] Emergency SOS 114 hotline with instant call action.
