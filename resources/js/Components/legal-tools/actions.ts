/** Prints only the element marked `.print-target` (see app.css, body.print-isolate). */
export function printResult(): void {
    document.body.classList.add('print-isolate');
    const done = () => {
        document.body.classList.remove('print-isolate');
        window.removeEventListener('afterprint', done);
    };
    window.addEventListener('afterprint', done);
    window.print();
}

/** POSTs the inputs and opens the returned PDF in a new tab (unsaved calculations). */
export async function openPdf(url: string, body: Record<string, unknown>): Promise<boolean> {
    const tab = window.open('', '_blank');
    const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/pdf', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
        credentials: 'same-origin',
    });
    if (!response.ok) {
        tab?.close();
        return false;
    }
    const blobUrl = URL.createObjectURL(await response.blob());
    if (tab) tab.location.href = blobUrl;
    else window.location.href = blobUrl;
    setTimeout(() => URL.revokeObjectURL(blobUrl), 60_000);
    return true;
}
