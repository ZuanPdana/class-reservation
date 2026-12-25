# Room reservation application guidelines

- Keep every user-facing string, validation message, notification and error in Bahasa Indonesia.
- Store timestamps and reservation instants in UTC and display all UI times in Asia/Jakarta.
- Derive roles from the authenticated account and enforce category, room, manager and report scopes.
- Protect room writes with a stable room row lock for SQLite and row-locking databases as supported.
- Do not log, trace or retain raw keypad payloads, plaintext codes or TOTP secrets.
- Keep outside keypad decisions authoritative in Laravel and devices only execute valid short-lived commands.
