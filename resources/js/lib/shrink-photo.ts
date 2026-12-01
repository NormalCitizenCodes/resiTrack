/** The longest side a photo of a document needs to stay readable. */
const MAX_SIDE = 2000;

/** Small enough to send as it is, even on a slow connection. */
const SMALL = 1.2 * 1024 * 1024;

/**
 * Makes a phone photo small enough to upload: resized and saved again as JPEG, turned the right
 * way up. A PDF, a small file, or a photo this browser cannot read is returned unchanged, and the
 * server decides.
 */
export async function shrinkPhoto(file: File): Promise<File> {
    if (!file.type.startsWith('image/') || file.size <= SMALL) {
        return file;
    }

    try {
        const photo = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            MAX_SIDE / Math.max(photo.width, photo.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(photo.width * scale);
        canvas.height = Math.round(photo.height * scale);

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        // JPEG has no see-through, so a transparent PNG would otherwise turn black.
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(photo, 0, 0, canvas.width, canvas.height);
        photo.close();

        const blob = await new Promise<Blob | null>((done) =>
            canvas.toBlob(done, 'image/jpeg', 0.85),
        );

        if (!blob || blob.size >= file.size) {
            return file;
        }

        return new File([blob], `${file.name.replace(/\.[^.]+$/, '')}.jpg`, {
            type: 'image/jpeg',
            lastModified: file.lastModified,
        });
    } catch {
        return file;
    }
}
