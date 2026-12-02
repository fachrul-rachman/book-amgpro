/** A quick "does this look like an email" check for the forms; the server does the real validation. */
export function isEmail(value: string): boolean {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value.trim());
}
