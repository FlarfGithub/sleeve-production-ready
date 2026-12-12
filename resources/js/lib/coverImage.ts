export type CoverImage = { image: HTMLImageElement; blob: Blob };

export async function decodeLayer(blob: Blob) {
  if (!['image/png', 'image/jpeg', 'image/webp'].includes(blob.type) || blob.size > 10 * 1024 * 1024)
    throw new Error('Invalid layer.');
  const url = URL.createObjectURL(blob);
  try {
    const image = new Image();
    image.src = url;
    await image.decode();
    if (Math.max(image.naturalWidth, image.naturalHeight) > 6000) throw new Error('Image dimensions exceed 6000 px.');
    return { image, blob };
  } finally {
    URL.revokeObjectURL(url);
  }
}

export async function downloadLayer(url: string, signal?: AbortSignal) {
  const timeout = AbortSignal.timeout(30000);
  const response = await fetch(url, {
    credentials: 'same-origin',
    redirect: 'error',
    cache: 'no-store',
    referrerPolicy: 'no-referrer',
    signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
  });
  if (!response.ok) throw new Error('Layer unavailable.');
  if (Number(response.headers.get('Content-Length')) > 10 * 1024 * 1024) throw new Error('Layer exceeds 10 MB.');
  return decodeLayer(await response.blob());
}
