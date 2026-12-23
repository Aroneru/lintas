import { Passkeys } from '@laravel/passkeys';
import { useSyncExternalStore } from 'react';

const neverChanges = () => () => {};

/**
 * Whether this browser knows passkeys. The server can't tell, but nearly every
 * browser does, so it draws them. Adding them later would push the rest down.
 */
export const usePasskeySupport = (): boolean =>
    useSyncExternalStore(
        neverChanges,
        () => Passkeys.isSupported(),
        () => true,
    );
