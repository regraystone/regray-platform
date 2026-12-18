/// <reference types="vite/client" />

interface ImportMetaEnv {
    readonly VITE_APP_NAME?: string;
    /** A public Mapbox token (pk.…); without one the maps show a link instead. */
    readonly VITE_MAPBOX_PUBLIC_TOKEN?: string;
}
