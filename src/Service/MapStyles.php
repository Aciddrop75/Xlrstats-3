<?php
declare(strict_types=1);

namespace App\Service;

/**
 * The map backgrounds an admin can choose (Dashboard → Map & location data).
 *
 * Leaflet itself has no "styles": the look comes from the tile server. These are tile servers that can be used from a
 * web page; the first group needs nothing, the second a free key from the provider. Every provider has usage terms:
 * the attribution line is always shown on the map, and heavy traffic needs your own account or tile server.
 */
class MapStyles
{
    private const OSM = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

    /**
     * @return array<string, array{label: string, group: string, url: string, attribution: string, maxZoom: int, dark: bool, key: string, subdomains: string, terms: string}>
     *   key: '' (none needed), 'carto', 'stadia' or 'custom'
     */
    public static function all(): array
    {
        $osmTiles = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

        return [
            'dark' => [
                'label' => 'Dark (OpenStreetMap, darkened in the browser)',
                'group' => 'nokey', 'url' => $osmTiles, 'attribution' => self::OSM, 'maxZoom' => 19, 'dark' => true,
                'key' => '', 'subdomains' => 'abc', 'terms' => 'https://operations.osmfoundation.org/policies/tiles/',
            ],
            'light' => [
                'label' => 'Standard (OpenStreetMap)',
                'group' => 'nokey', 'url' => $osmTiles, 'attribution' => self::OSM, 'maxZoom' => 19, 'dark' => false,
                'key' => '', 'subdomains' => 'abc', 'terms' => 'https://operations.osmfoundation.org/policies/tiles/',
            ],
            'topo' => [
                'label' => 'Topographic (OpenTopoMap)',
                'group' => 'nokey', 'url' => 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
                'attribution' => self::OSM . ', <a href="https://opentopomap.org">OpenTopoMap</a> (<a href="https://creativecommons.org/licenses/by-sa/3.0/">CC-BY-SA</a>)',
                'maxZoom' => 17, 'dark' => false, 'key' => '', 'subdomains' => 'abc', 'terms' => 'https://opentopomap.org/about',
            ],
            'cyclosm' => [
                'label' => 'Bright streets (CyclOSM)',
                'group' => 'nokey', 'url' => 'https://{s}.tile-cyclosm.openstreetmap.fr/cyclosm/{z}/{x}/{y}.png',
                'attribution' => self::OSM . ', <a href="https://www.cyclosm.org">CyclOSM</a>',
                'maxZoom' => 20, 'dark' => false, 'key' => '', 'subdomains' => 'abc', 'terms' => 'https://www.cyclosm.org',
            ],
            'esri-street' => [
                'label' => 'Streets (Esri World Street Map)',
                'group' => 'nokey', 'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}',
                'attribution' => 'Tiles &copy; Esri &mdash; Source: Esri, DeLorme, NAVTEQ, USGS, and others',
                'maxZoom' => 19, 'dark' => false, 'key' => '', 'subdomains' => 'abc', 'terms' => 'https://www.esri.com/en-us/legal/terms/full-master-agreement',
            ],
            'esri-imagery' => [
                'label' => 'Satellite (Esri World Imagery)',
                'group' => 'nokey', 'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                'attribution' => 'Tiles &copy; Esri &mdash; Source: Esri, Maxar, Earthstar Geographics, and the GIS User Community',
                'maxZoom' => 19, 'dark' => false, 'key' => '', 'subdomains' => 'abc', 'terms' => 'https://www.esri.com/en-us/legal/terms/full-master-agreement',
            ],
            'carto-dark' => [
                'label' => 'Dark Matter (CARTO)',
                'group' => 'key', 'url' => 'https://basemaps.cartocdn.com/rastertiles/dark_all/{z}/{x}/{y}{r}.png?key={key}',
                'attribution' => self::OSM . ' &copy; <a href="https://carto.com/attributions">CARTO</a>',
                'maxZoom' => 20, 'dark' => false, 'key' => 'carto', 'subdomains' => 'abc', 'terms' => 'https://carto.com/basemaps/apikey/',
            ],
            'carto-light' => [
                'label' => 'Positron (CARTO)',
                'group' => 'key', 'url' => 'https://basemaps.cartocdn.com/rastertiles/light_all/{z}/{x}/{y}{r}.png?key={key}',
                'attribution' => self::OSM . ' &copy; <a href="https://carto.com/attributions">CARTO</a>',
                'maxZoom' => 20, 'dark' => false, 'key' => 'carto', 'subdomains' => 'abc', 'terms' => 'https://carto.com/basemaps/apikey/',
            ],
            'stadia-dark' => [
                'label' => 'Alidade Smooth Dark (Stadia Maps)',
                'group' => 'key', 'url' => 'https://tiles.stadiamaps.com/tiles/alidade_smooth_dark/{z}/{x}/{y}{r}.png?api_key={key}',
                'attribution' => '&copy; <a href="https://stadiamaps.com/">Stadia Maps</a> &copy; <a href="https://openmaptiles.org/">OpenMapTiles</a> ' . self::OSM,
                'maxZoom' => 20, 'dark' => false, 'key' => 'stadia', 'subdomains' => 'abc', 'terms' => 'https://stadiamaps.com/',
            ],
            'stadia-light' => [
                'label' => 'Alidade Smooth (Stadia Maps)',
                'group' => 'key', 'url' => 'https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}{r}.png?api_key={key}',
                'attribution' => '&copy; <a href="https://stadiamaps.com/">Stadia Maps</a> &copy; <a href="https://openmaptiles.org/">OpenMapTiles</a> ' . self::OSM,
                'maxZoom' => 20, 'dark' => false, 'key' => 'stadia', 'subdomains' => 'abc', 'terms' => 'https://stadiamaps.com/',
            ],
            'custom' => [
                'label' => 'My own tile server (address below)',
                'group' => 'custom', 'url' => '', 'attribution' => self::OSM, 'maxZoom' => 19, 'dark' => false,
                'key' => 'custom', 'subdomains' => 'abc', 'terms' => '',
            ],
        ];
    }

    /**
     * Old names from earlier releases.
     *
     * @param string $id Style id
     * @return string
     */
    public static function normalise(string $id): string
    {
        $id = strtolower(trim($id));
        if ($id === 'osm') {
            return 'light';
        }

        return isset(self::all()[$id]) ? $id : 'dark';
    }

    /**
     * What the map needs: tile address, attribution and so on, for a chosen style and the saved keys.
     * A style that needs a key which is missing turns into the key-less dark map.
     *
     * @param string $id Style id
     * @param array<string, mixed> $settings Saved settings (cartoKey, stadiaKey, customUrl, customAttribution)
     * @return array{id: string, url: string, attribution: string, maxZoom: int, dark: bool, subdomains: string, fellBack: bool}
     */
    public static function resolve(string $id, array $settings): array
    {
        $styles = self::all();
        $id = self::normalise($id);
        $style = $styles[$id];
        $fellBack = false;
        $url = $style['url'];
        $attribution = $style['attribution'];

        if ($style['key'] === 'carto' || $style['key'] === 'stadia') {
            $key = trim((string)($settings[$style['key'] . 'Key'] ?? ''));
            if ($key === '' || !preg_match('/^[A-Za-z0-9_\-]{6,100}$/', $key)) {
                $fellBack = true;
            } else {
                $url = str_replace('{key}', $key, $url);
            }
        } elseif ($style['key'] === 'custom') {
            $url = trim((string)($settings['customUrl'] ?? ''));
            if (!preg_match('#^https://[^\s"\'<>]+$#i', $url) || !str_contains($url, '{z}')) {
                $fellBack = true;
            } else {
                $custom = trim((string)($settings['customAttribution'] ?? ''));
                $attribution = $custom !== '' ? htmlspecialchars($custom, ENT_QUOTES) : self::OSM;
            }
        }
        if ($fellBack) {
            $style = $styles['dark'];

            return ['id' => 'dark', 'url' => $style['url'], 'attribution' => $style['attribution'], 'maxZoom' => $style['maxZoom'],
                'dark' => true, 'subdomains' => $style['subdomains'], 'fellBack' => true];
        }

        return ['id' => $id, 'url' => $url, 'attribution' => $attribution, 'maxZoom' => $style['maxZoom'],
            'dark' => $style['dark'], 'subdomains' => $style['subdomains'], 'fellBack' => false];
    }
}
