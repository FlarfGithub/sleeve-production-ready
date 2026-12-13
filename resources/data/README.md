# Sleeve Tickets geography

`ticket-outlines.json` holds land and internal border paths in tenths of degrees (north is negative Y), derived from public-domain Natural Earth 1:110m via world-atlas. The low-poly canvas renders these locally without loading WebGL or remote tiles.

`ticket-cities.json` contains city slugs mapped to `[latitude, longitude]`, rounded to three decimals. Based on [GeoNames](https://www.geonames.org/) via [all-the-cities](https://www.npmjs.com/package/all-the-cities), licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Includes capitals, cities of at least 50,000 residents and Romanian towns of at least 4,000 residents in that snapshot. For duplicate names the most populous result wins. Common aliases such as București and Cluj are included. Coordinates are approximate; cities outside this index still appear in search.

The globe texture `resources/js/assets/ticket-earth.webp` uses public-domain [Natural Earth](https://www.naturalearthdata.com/) 1:50m country outlines via world-atlas and lights derived from the same GeoNames data.

`ticket-height.png` is a local equirectangular height map derived from [AWS Terrain Tiles](https://registry.opendata.aws/terrain-tiles/) Terrarium zoom 3. Ocean depths are clipped and elevations square-root scaled for visibility at globe scale. Detailed views request terrain tiles from AWS and vector tiles from [OpenFreeMap](https://openfreemap.org/) (OpenMapTiles and [OpenStreetMap contributors](https://www.openstreetmap.org/copyright)). Building heights may be estimated. Only the viewport determines tile requests; search terms and ticket records remain local.
