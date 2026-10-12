/**
 * Draws the resident's ID card as a picture (PNG) and starts the download, so a resident can
 * keep a copy in their phone's photos. Drawn by hand on a canvas rather than copied from the
 * page, so it needs no extra library and looks the same on every phone.
 */

export type IdCardImageData = {
    fullName: string;
    initials: string;
    residentId: string;
    place: string;
    qrSvg: string;
    verified: boolean;
    fields: { label: string; value: string }[];
    labels: {
        card: string;
        verified: string;
        scan: string;
        notOfficial: string;
    };
};

const NAVY = '#0b3d91';
const NAVY_SOFT = '#1858bd';
const CYAN = '#18bfe3';
const GREEN = '#2eaf7d';
const INK = '#14213d';
const MUTED = '#5b6b85';

// The ID-1 card shape (85.6 by 54 mm), drawn at a size that stays sharp when zoomed.
const W = 1284;
const H = 810;

function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = reject;
        image.src = src;
    });
}

function roundedRect(
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    w: number,
    h: number,
    r: number,
) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

/** Shortens text with an ellipsis until it fits the width. */
function fit(ctx: CanvasRenderingContext2D, text: string, width: number) {
    if (ctx.measureText(text).width <= width) {
        return text;
    }

    let cut = text;

    while (cut.length > 1 && ctx.measureText(`${cut}…`).width > width) {
        cut = cut.slice(0, -1);
    }

    return `${cut}…`;
}

export async function downloadIdCardImage(
    data: IdCardImageData,
    fileName: string,
) {
    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return;
    }

    await document.fonts?.ready;
    const font = getComputedStyle(document.body).fontFamily || 'sans-serif';
    const set = (weight: number, size: number) => {
        ctx.font = `${weight} ${size}px ${font}`;
    };

    // Card body, clipped to rounded corners.
    roundedRect(ctx, 0, 0, W, H, 40);
    ctx.save();
    ctx.clip();
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);

    // Header band with the brand wave.
    const header = 170;
    const band = ctx.createLinearGradient(0, 0, W, header);
    band.addColorStop(0, NAVY);
    band.addColorStop(1, NAVY_SOFT);
    ctx.fillStyle = band;
    ctx.fillRect(0, 0, W, header);

    ctx.globalAlpha = 0.9;
    ctx.fillStyle = GREEN;
    ctx.beginPath();
    ctx.moveTo(W * 0.62, header);
    ctx.bezierCurveTo(W * 0.78, header - 40, W * 0.88, 40, W, 30);
    ctx.lineTo(W, header);
    ctx.closePath();
    ctx.fill();
    ctx.globalAlpha = 0.85;
    ctx.fillStyle = CYAN;
    ctx.beginPath();
    ctx.moveTo(W * 0.7, header);
    ctx.bezierCurveTo(W * 0.82, header - 20, W * 0.9, 90, W, 80);
    ctx.lineTo(W, header);
    ctx.closePath();
    ctx.fill();
    ctx.globalAlpha = 1;

    try {
        const logo = await loadImage('/images/resitrack-logo.png');
        ctx.fillStyle = '#ffffff';
        roundedRect(ctx, 48, 40, 92, 92, 16);
        ctx.fill();
        ctx.drawImage(logo, 56, 48, 76, 76);
    } catch {
        // The card still reads fine without the logo.
    }

    ctx.fillStyle = CYAN;
    set(700, 26);
    ctx.fillText(data.labels.card.toUpperCase(), 168, 78);
    ctx.fillStyle = '#ffffff';
    set(700, 34);
    ctx.fillText(fit(ctx, data.place, W * 0.5), 168, 120);

    // Initials, name and the verified mark.
    const left = 56;
    ctx.fillStyle = '#e6eefb';
    ctx.beginPath();
    ctx.arc(left + 58, 270, 58, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = NAVY_SOFT;
    set(700, 40);
    ctx.textAlign = 'center';
    ctx.fillText(data.initials, left + 58, 284);
    ctx.textAlign = 'left';

    ctx.fillStyle = INK;
    set(700, 44);
    ctx.fillText(fit(ctx, data.fullName, 600), left + 140, 262);

    if (data.verified) {
        set(600, 24);
        const label = `✓ ${data.labels.verified}`;
        const width = ctx.measureText(label).width + 36;
        ctx.fillStyle = '#e3f5ec';
        roundedRect(ctx, left + 140, 282, width, 42, 21);
        ctx.fill();
        ctx.fillStyle = '#17795a';
        ctx.fillText(label, left + 158, 311);
    }

    // The details, two to a row.
    data.fields.forEach((field, index) => {
        const column = index === 0 ? 0 : (index - 1) % 2;
        const row = index === 0 ? 0 : Math.floor((index - 1) / 2) + 1;
        const x = left + column * 330;
        const y = 400 + row * 100;

        ctx.fillStyle = MUTED;
        set(600, 20);
        ctx.fillText(field.label.toUpperCase(), x, y);
        ctx.fillStyle = INK;
        set(index === 0 ? 700 : 600, index === 0 ? 34 : 30);
        ctx.fillText(fit(ctx, field.value, index === 0 ? 640 : 300), x, y + 40);
    });

    // QR code on a white tile with a light border.
    const qrSize = 340;
    const qrX = W - qrSize - 72;
    const qrY = 220;
    ctx.strokeStyle = '#d9e2f0';
    ctx.lineWidth = 3;
    roundedRect(ctx, qrX - 18, qrY - 18, qrSize + 36, qrSize + 36, 20);
    ctx.stroke();

    try {
        const svgUrl = URL.createObjectURL(
            new Blob([data.qrSvg], { type: 'image/svg+xml' }),
        );
        const qr = await loadImage(svgUrl);
        ctx.imageSmoothingEnabled = false;
        ctx.drawImage(qr, qrX, qrY, qrSize, qrSize);
        URL.revokeObjectURL(svgUrl);
    } catch {
        // Without the code the picture still identifies the resident.
    }

    ctx.fillStyle = MUTED;
    set(600, 24);
    ctx.textAlign = 'center';
    ctx.fillText(data.labels.scan, qrX + qrSize / 2, qrY + qrSize + 56);

    // Footer: what the card is, and what it is not.
    ctx.fillStyle = '#f2f5fa';
    ctx.fillRect(0, H - 70, W, 70);
    ctx.fillStyle = MUTED;
    set(500, 22);
    ctx.fillText(data.labels.notOfficial, W / 2, H - 27);
    ctx.textAlign = 'left';
    ctx.restore();

    const link = document.createElement('a');
    link.download = fileName;
    link.href = canvas.toDataURL('image/png');
    link.click();
}
