# ADR 0011: The server draws the first view of every page

**Status:** Accepted on 2026-12-19
**Date:** 2026-12-19

## Context

React normally draws a page in the browser. Until all scripts have arrived and run, people see an empty page. Measured on a slowed-down connection (1.6 Mbps, 150 ms for a round trip) and a slowed-down processor, that took 3.1 to 3.6 seconds. [The specification](../spec.md) asks for 2.5 seconds or less, and for Inertia's server-side rendering on pages of students and lecturers.

Lighthouse didn't show the problem. It reported 0.6 seconds, because by default it *calculates* a slow connection, and leaves out scripts that don't block the page.

Measured again on 2026-12-23 with the repaired speed test ([README](../../README.md#performance)), the scripts of a page arrive after 1.9 to 2.4 seconds and then still have to run. Drawn by the server, a page shows after 1.1 to 1.3 seconds. So the decision stays.

## Decision

- A small Node program draws the first view of every page. It runs in its own container next to the app. After that, React takes over in the browser and the app works as before.
- It's on in Docker and in the browser tests, and off with `composer dev`, so there is one program less to run while developing.
- When the program isn't there, fails, or needs more than 2 seconds, the browser draws the page itself. The app writes a warning to its log, without the data of the page.

## Options considered

| Option | For | Against |
|---|---|---|
| **Draw every page on the server** | Text is there before the scripts. One way of working for all pages | One more container (about 50 MB of memory). Code must also run without a browser |
| Only pages of students and lecturers | Less work for the server | Two ways of working. Admins and schedulers use phones too |
| Only smaller scripts and fewer fonts | No extra container | Saves about half a second, which isn't enough |

## Consequences

- Code that runs while React draws can't use `window`, `document` or the size of the screen. Code in effects and event handlers can. Leaflet is only loaded in the browser.
- The server draws pages for many people, so nothing about one person may stay in its memory. The language is set right before each page, and React draws a page in one go. The test with people who use the app at the same time checks this.
- Server and browser must write exactly the same text, or React draws the whole page again. So our own code writes numbers and dates (`resources/js/lib/i18n.ts` and `format.ts`, dates since 2026-12-24): with `Intl`, Node and Chrome put different spaces in a period. Texts are only looked up while a page is drawn, because the server loads all files before it knows the language.
- Every browser test also fails when the browser doesn't agree with what the server drew, and `tests/Browser/server-drawn.spec.ts` opens every page for that.
- Pages that are too heavy for this, such as the timetable editor in Milestone 4, can be left out with Inertia's `withoutSsr`.
- The map itself can't be drawn on the server, and on a slow phone it needs about 4 seconds for its code and its background. So the server also draws the campus with its zones and buildings as a picture, which the map page shows until the map is ready (`app/Gis/MapPreview.php`, added on 2026-12-22). The picture is part of the page. As a file of its own it shared the slow connection with the scripts and arrived only after 2.4 seconds. The map of moves in a schedule does the same since 2026-12-29 (`resources/js/map/moves-preview.ts`). Its lines come from the same code as the ones on the map, so they look the same in both.
