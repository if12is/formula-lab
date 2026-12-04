import ar from '../../../lang/ar.json';

/** Fills {name} placeholders: fill('{count} filters', { count: 3 }) -> '3 filters'. */
function fill(text, params) {
    return params ? text.replace(/\{(\w+)\}/g, (match, name) => (name in params ? String(params[name]) : match)) : text;
}

/**
 * The renderer's only way to print UI text: strings live in apps/desktop/lang/ar.json. A missing key prints the key itself
 * (visible in review), never an invented sentence.
 */
export function useT() {
    const t = (key, params) => fill(ar[key] ?? key, params);

    /** The message of a thrown IPC error: its domain code ("percent_invalid: 100.5") through errors.* when known. */
    const errorText = (error) => {
        const code = /([a-z][a-z_]+)(?::|$)/.exec(String(error?.message ?? '').replace(/^Error invoking remote method '[^']+': \w*Error: /, ''))?.[1];

        return code && `errors.${code}` in ar ? t(`errors.${code}`) : t('errors.unknown');
    };

    return { t, errorText };
}
