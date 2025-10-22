PHP Log Monitor
================

A small web UI for tailing and streaming server log files (via `logs.php`) with convenient features for searching, highlighting, and persisting common settings.

Features
--------
- Tail: fetch last N lines from the server via `logs.php?action=tail`.
- Stream: live tail via Server-Sent Events (`logs.php?action=stream`).
- Search box: highlight matches in the displayed logs.
- Highlighting: matched text is wrapped in `<mark>` and styled for visibility.
- Date styling: detected leading timestamps are shown slightly dimmer for easier scanning.
- Settings persistence: chosen log `File` and `Lines` are saved to `localStorage` and restored on reload.

Files
-----
- `index.html` — main UI.
- `logs.js` — client-side logic: tailing, streaming, highlighting, date-wrapping, and settings persistence.
- `logs.php` — server endpoint used for tail and stream (not included in this README; must be present on server).
- `admin.css` — styles for the admin UI and log view.

Quick start
-----------
1. Put this folder inside a web server (e.g., Apache, Nginx with PHP) so `logs.php` can be called.
2. Open `index.html` in a browser via your webserver URL (for example: `http://localhost/logs/index.html`).
3. `File`: type the absolute path to the log file you want to inspect (default is `/var/log/apache2/error.log`).
4. `Lines`: number of lines to request for the `Tail` action.
5. Click `Tail` to fetch the last N lines.
6. Click `Start Stream` to open a live SSE stream of new lines (click `Stop Stream` to close it).
7. Use the `Search` input to highlight matches. Click `Clear Search` to clear the search field.
8. `Clear` empties the visible log buffer (it doesn't remove the source file).

Notes on server-side
--------------------
- `logs.php` must implement two actions (tail and stream). The client expects JSON for `action=tail` with shape:

  {
    "file": "/path/to/file",
    "lines": ["line1", "line2", ...]
  }

- For streaming, `logs.php?action=stream` should return an SSE stream emitting events named `line` with the line text as `data`.

Security
--------
- Be careful exposing arbitrary server log files through a web UI. Consider restricting which files can be inspected or protecting the UI with authentication.
- This client escapes HTML from log lines before inserting into the page to reduce injection risk.

Troubleshooting
---------------
- "Fetch error" messages show up in the log box when `logs.php` returns an error or can't be reached.
- If SSE `Start Stream` fails, ensure the server-side endpoint sends proper SSE headers and keeps the connection open.
- If settings don't persist, check browser localStorage availability or privacy mode restrictions.

Customization
-------------
- Change highlight color in `admin.css` (look for the `mark` selector).
- Adjust timestamp detection in `logs.js` (`wrapDate()` function) to match your log format.
- Add a "pause autoscroll" checkbox if you want to inspect older log lines without jumping to the bottom.

Contact / further work
----------------------
If you want, I can:
- Add pause-autoscroll and next/previous-match navigation.
- Store per-file preferences (different line counts per file).
- Add keyboard shortcuts for search and navigation.
