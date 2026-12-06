# M-CARE live calling with Vonage Voice API

The Vonage integration places one real Rwanda PSTN call at a time from an authorized staff action. It uses the official `POST https://api.nexmo.com/v1/calls/` endpoint with an application JWT signed using the Vonage private key. Vonage's returned call-leg UUID is stored separately from M-CARE's internal call ID. Status is changed only by authenticated Vonage events; an accepted API request is shown as **initiating**, not as a successful or answered call.

## Deployment prerequisites

1. On an existing database without Vonage support, apply `migrations/019_vonage_voice_calls.sql` once to the MySQL/MariaDB database configured by `inc/connect.php`. Fresh installs using `mysql_schema.sql` already include these tables.
2. Copy the settings from `apache/mcare-vonage.conf.example` into a private Apache/PHP environment configuration. Do not put Vonage credentials in the project-root `.env`. Keep `VONAGE_PRIVATE_KEY_PATH` outside the public web root and readable only by the PHP service account. Never upload the PEM key to this repository or serve it from Apache.
3. Set `MCARE_PUBLIC_BASE_URL` to the externally reachable HTTPS application root, including `/care` if deployed in that subdirectory. Check that all four `/voice/*.php` URLs return through the same public host.
4. In the Vonage Application's Voice capability, enable signed webhooks and set the application `fallback_answer_url` to `https://<host>/care/voice/fallback.php`. Per-call answer and event URLs are sent by the call API. The fallback handler recovers the original call's one-time webhook token from Vonage's signed `original_request.url` payload. The application must be linked to the authorized PSTN caller ID in `VONAGE_CALLER_ID`.
5. Upload clinician-approved Kinyarwanda WAV audio for `outbound_welcome`, `outbound_vonage_menu`, `outbound_general_info`, `outbound_callback_ack`, `outbound_goodbye`, and `outbound_invalid`. Vonage does not list Kinyarwanda as a supported Voice TTS language, so the Kinyarwanda path fails closed without audio. English may use its configured text prompt or uploaded audio.
6. Confirm account outbound calling permissions, account credit, Rwanda destination enablement, and permitted caller ID in the Vonage dashboard/support channel before the physical-phone test.

The webhook handlers validate the Vonage-signed JWT Authorization header using `VONAGE_SIGNATURE_SECRET` and `VONAGE_API_KEY`. They persist event payloads and keypad input with unique event digests to make retries idempotent. Vonage retries webhook delivery when callbacks are not acknowledged; keep the endpoints fast and publicly reachable. The fallback URL returns a short safe message and ends the call if the IVR cannot continue.

## IVR behavior

The staff interface is available on a consented woman's profile and the outbound call page. It offers English/Kinyarwanda and the approved `maternal_wellbeing` or `danger_signs` script. The menu supports `1` for general information, `2` to request a care-team call-back, `9` for urgent support, and `0` to end. Urgent requests create a callback request visible in the existing scoped care-team request list; they are not a diagnosis or emergency dispatch service. Do not use it as the only route for emergency care.

The system does not record call audio. It saves the DTMF digit, menu step, webhook time, Vonage UUID, status transitions, duration, and provider failure reason. It limits each recipient to one call per 24 hours, allows up to two retries only for eligible failed/no-answer/busy calls, requires recorded call consent, limits to one selected recipient per action, and applies the configured concurrency cap.

## Account and physical-call verification

The application cannot verify account-specific routing permissions, MTN Rwanda interconnect, an account's authorized caller ID, or available balance without access to the Vonage dashboard/account. Vonage's current API-trial guidance says Voice calls during trial are limited to the account's registered number. The dashboard may therefore reject a call to another MTN handset until the account restrictions are removed. The M-CARE interface displays the real Vonage HTTP status and response body when a request is rejected.

An HTTP `200` from M-CARE means only that Vonage accepted a create-call request and returned a call UUID. A real integration check requires a public HTTPS deployment, valid Vonage credentials and application setup, approved prompts, and the staff member selecting the physical MTN number whose call consent is recorded. Completion is verified only when Vonage reports the call's events, the handset rings and answers, the recipient hears the selected-language prompt, and the saved DTMF response appears in M-CARE history. No physical call has been claimed or counted as verified by this code change.

## Official references

- [Vonage Voice API reference](https://developer.vonage.com/en/api/voice)
- [Voice API call flow](https://developer.vonage.com/en/voice/voice-api/concepts/call-flow)
- [NCCO `input` and `talk` actions](https://developer.vonage.com/en/voice/voice-api/ncco-reference)
- [Voice webhook reference and signed callbacks](https://developer.vonage.com/en/voice/voice-api/webhook-reference)
- [Vonage trial-number restrictions](https://api.support.vonage.com/hc/en-us/articles/204014853-How-do-I-add-test-numbers-during-my-Vonage-API-trial)
