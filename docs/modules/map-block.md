# Map block

The Block Builder offers **Media → Map**. The address/caption follows the
content language. The provider, coordinates, embed URL, zoom and height are
shared across languages.

- **Directions link only:** Opens Google Maps in another tab on click; no map
  is embedded.
- **Google Maps:** Use the sharing panel’s “Embed a map” HTML or its URL.
  Featherly extracts only the supported Google Maps embed URL and never renders
  the supplied HTML. An address supplies a separate directions link.
- **OpenStreetMap:** Enter decimal latitude and longitude; adjust zoom and
  height. The fallback opens the location on OpenStreetMap.

The public iframe is not present until the visitor explicitly loads that map.
This choice is per block and is not stored. The visitor can remove the embed
again. This does not grant analytics or other consent. Editor canvases and
previews use a placeholder and do not contact providers. The CSP allows only
the two supported map endpoints for external frames; no general scripting or
custom iframe option is provided.
