import { randomBytes } from 'crypto';

/**
 * Every SKU and every website, store and store view code the suite makes carries this suffix, so a
 * run never meets the data of another run, and data a killed run left behind is easy to find.
 *
 * A store-run wrapper sets `RUN_MARKER` and sweeps the store for rows that contain it after the run,
 * so the marker leads the suffix when it is set. The random part keeps two workers or two runs apart.
 */
export const RUN_SUFFIX = `${runMarker()}${randomBytes(3).toString('hex')}`;

let made = 0;

/**
 * A SKU no other product has, which is also its URL key.
 */
export function uniqueSku(label: string): string {
    made += 1;

    return `e2e-vof-${label}-${RUN_SUFFIX}-${made}`;
}

function runMarker(): string {
    const marker = process.env.RUN_MARKER ?? '';
    if (!/^[a-z0-9]*$/.test(marker)) {
        throw new Error('RUN_MARKER must be lowercase letters and digits, as Magento store codes allow.');
    }

    return marker;
}
