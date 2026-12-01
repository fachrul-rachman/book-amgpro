/** Same-origin JSON POST with Laravel's CSRF protection (the XSRF-TOKEN cookie is echoed back as a header). */
export async function postJson<T>(
    url: string,
    body: Record<string, unknown>,
): Promise<{ status: number; data: T | null }> {
    const token = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
        },
        body: JSON.stringify(body),
    });

    return {
        status: response.status,
        data: response.headers.get('content-type')?.includes('json')
            ? ((await response.json()) as T)
            : null,
    };
}
