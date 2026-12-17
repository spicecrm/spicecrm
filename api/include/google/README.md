# Google APIs used by SpiceCRM

Which Google Cloud APIs have to be enabled for which SpiceCRM service, and which setting carries the
credential. Enable an API under *APIs & Services → Library* in the Google Cloud Console, on the project
the key belongs to.

All settings below live in the `config` table, category `googleapi`, and are edited in
**Administration → APIs → API Settings → Google API Settings** (`GoogleAPISettings`).

## Maps Platform — the routes in this directory

`GoogleAPIRestHandler` reads `geocodingkey` and falls back to `mapskey` when it is empty, so one key
can serve all four — but each API still has to be enabled individually.

| Google Cloud API | Setting | Used by | Without it |
|---|---|---|---|
| Geocoding API | `geocodingkey` → `mapskey` | `reverseGeocode()`, `geocodeAddress()` — the current location field, the address a pair of coordinates lies at | no address is resolved; callers leave the field as it is |
| Places API | `geocodingkey` → `mapskey` | `search()`, `autocomplete()`, `getplacedetails()` — the place search and autocomplete inputs | the inputs find nothing |
| Directions API | `geocodingkey` → `mapskey` | `routeDistance()` — the calculated distance on travel mileages | the distance comes back 0 |
| Time Zone API | `geocodingkey` → `mapskey` | `timezoneAt()` — the zone a travel receipt was scanned in, which the date and time printed on it are read as local time in | the receipt times are read in the time zone of the user instead |
| Maps JavaScript API | `mapskey` | the map components in the browser, loaded from the `maps.googleapis` row in `sysuilibs` with the `geometry` library | no map renders |

The key never leaves the backend. The `google_api` capability only reports *that* one is configured,
plus a `geocoding` and a `routing` flag the frontend uses to decide whether to offer a lookup at all.

## Translation

| Google Cloud API | Setting | Used by |
|---|---|---|
| Cloud Translation API (v2, API key) | `languagekey` | `SpiceLanguagesRESTHandler::translateLabels()` — translating language labels |
| Cloud Translation API (v3, service account) | `translate_service_user_key` | `SpiceLanguagesRESTHandler::translateDocument()` — translating a .docx through `TranslationServiceClient` |

`translate_service_user_key` holds the whole service account JSON; its `project_id` is what the v3
request is addressed to.

## Sign-in and user impersonation

| Google Cloud API / setup | Setting | Used by |
|---|---|---|
| OAuth client of type *Web application* (no API to enable) | `clientid` | the *Sign in with Google* button and the GSuite login pane, through the `google_oauth` capability |
| Service account with domain-wide delegation | `serviceuserkey`, `serviceuserscope` | `GoogleAuthenticate` and `GoogleOAuthImpersonation` — they sign a JWT whose `sub` is the SpiceCRM user, so every call below acts as that user |
| Google Calendar API | `serviceuserkey` + the `calendar` scope | `GoogleCalendar` — reading, writing and watching calendar events |
| Gmail API | `serviceuserkey` + a `gmail.*` scope | `GmailHandler` and `PersonalGmailHandler` — the Gmail mailbox transports |
| Google Tasks API | the OAuth session token, not the service account | `GoogleTasks` |

The checkboxes on the settings screen write `serviceuserscope` as a space separated list of full scope
URLs under `https://www.googleapis.com/auth/` — `calendar`, `gmail.readonly`, `gmail.compose`,
`gmail.modify`, `contacts`. Enabling an API in the Cloud Console is not enough for these — the service
account's client ID has to be authorized for the same scopes in the Google Workspace Admin console, or
every impersonated call comes back `unauthorized_client`.

`notificationhost` is the address Google posts calendar push notifications to (`events/watch`). It has
to be a publicly reachable HTTPS URL on a domain verified in the Cloud Console; Google rejects the
watch request otherwise, and no calendar change reaches SpiceCRM.

## Notes

- A disabled API answers `REQUEST_DENIED` with *"This API is not activated on your API project"*. The
  handlers treat that the same as "nothing found", so the feature degrades quietly instead of reporting
  an error — curl the endpoint directly with the configured key when a lookup keeps coming back empty.
- `calendarconfig` is on the settings screen but nothing reads it; it is legacy.
- The `contacts` scope can be selected, but no backend code calls the People API.
- Cloud Natural Language (`GoogleLanguage`, sentiment analysis) does **not** use these settings — its
  key sits in its own config category, `googlelanguage.apikey`.
