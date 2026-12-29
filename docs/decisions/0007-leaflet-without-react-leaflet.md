# ADR 0007: Use Leaflet directly instead of react-leaflet

**Status:** Accepted on 2026-12-18. This replaces react-leaflet in the specification.
**Date:** 2026-12-18

## Context

The specification asks for Leaflet through react-leaflet. Leaflet is BSD-2-Clause. react-leaflet 5 uses the Hippocratic License 2.1 [M6], which adds conditions about human rights law, public arbitration and indemnity. A university's legal team may not accept it, and it makes the licensing of this project harder to explain.

## Decision

Write a small React wrapper around Leaflet, and use Leaflet-Geoman (free version, MIT) for drawing.

## Options considered

| Option | For | Against |
|---|---|---|
| **Leaflet with a small wrapper** | Clear license, less JavaScript, full control over the canvas renderer | About 150 lines to write and test |
| react-leaflet | Ready to use, well known | The license |
| MapLibre GL with Terra Draw | Modern vector maps, open licenses | Much larger download, and it needs a vector tile source |

## Consequences

- The map code stays in one folder, so changing to another library later affects little else. By now it has three maps: the campus, a route, and the moves that don't fit. They share the background, the credit and the controls.
- Going back to react-leaflet would change nothing else in the plan.
