import type { jsPDF } from "jspdf";

export const TOURNAMENT_PDF_HEADER_BG: [number, number, number] = [18, 37, 74];
export const TOURNAMENT_PDF_HEADER_ACCENT: [number, number, number] = [
	184, 146, 58,
];
export const TOURNAMENT_PDF_TABLE_HEAD: [number, number, number] = [18, 37, 74];
export const TOURNAMENT_PDF_ROW_ALT: [number, number, number] = [243, 246, 251];
export const TOURNAMENT_PDF_TEXT: [number, number, number] = [15, 27, 51];
export const TOURNAMENT_PDF_MUTED: [number, number, number] = [91, 105, 133];
export const TOURNAMENT_PDF_LINE: [number, number, number] = [221, 229, 241];
export const TOURNAMENT_PDF_SOFT: [number, number, number] = [229, 235, 255];

export const TOURNAMENT_PDF_MARGIN = 12;
export const TOURNAMENT_PDF_HEADER_HEIGHT = 28;

let logoDataUrl: string | null | undefined;

export function sanitizeTournamentPdfFileName(
	fileBaseName: string,
	fallback = "export",
): string {
	const safe = fileBaseName
		.trim()
		.replace(/[^\p{L}\p{N}\-_]+/gu, "-")
		.replace(/-+/g, "-")
		.replace(/^-|-$/g, "")
		.slice(0, 80);

	return safe || fallback;
}

export async function loadTournamentPdfLogo(): Promise<string | null> {
	if (logoDataUrl !== undefined) {
		return logoDataUrl;
	}
	try {
		const response = await fetch("/favicon.png");
		if (!response.ok) {
			logoDataUrl = null;
			return null;
		}
		const buffer = await response.arrayBuffer();
		logoDataUrl = `data:image/png;base64,${arrayBufferToBase64(buffer)}`;
		return logoDataUrl;
	} catch {
		logoDataUrl = null;
		return null;
	}
}

export function drawTournamentPdfHeader(
	doc: jsPDF,
	tournamentName: string,
	subtitle: string,
	logo: string | null,
): void {
	const pageWidth = doc.internal.pageSize.getWidth();
	const margin = TOURNAMENT_PDF_MARGIN;
	const headerHeight = TOURNAMENT_PDF_HEADER_HEIGHT;
	const logoSize = 16;
	const textX = logo ? margin + logoSize + 4 : margin;

	doc.setFillColor(...TOURNAMENT_PDF_HEADER_BG);
	doc.rect(0, 0, pageWidth, headerHeight, "F");
	doc.setFillColor(...TOURNAMENT_PDF_HEADER_ACCENT);
	doc.rect(0, headerHeight, pageWidth, 1.2, "F");

	if (logo) {
		doc.setFillColor(255, 255, 255);
		doc.roundedRect(margin, 6, logoSize, logoSize, 1.6, 1.6, "F");
		doc.addImage(
			logo,
			"PNG",
			margin + 0.7,
			6.7,
			logoSize - 1.4,
			logoSize - 1.4,
		);
	}

	doc.setTextColor(255, 255, 255);
	doc.setFont("helvetica", "bold");
	let titleSize = 15;
	doc.setFontSize(titleSize);
	const maxTitleWidth = pageWidth - textX - margin;
	while (doc.getTextWidth(tournamentName) > maxTitleWidth && titleSize > 10) {
		titleSize -= 0.5;
		doc.setFontSize(titleSize);
	}
	doc.text(tournamentName, textX, 13);

	doc.setFont("helvetica", "normal");
	doc.setFontSize(10);
	doc.setTextColor(230, 234, 242);
	doc.text(subtitle, textX, 21);
}

export function drawTournamentPdfFooters(doc: jsPDF): void {
	const pageWidth = doc.internal.pageSize.getWidth();
	const pageHeight = doc.internal.pageSize.getHeight();
	const margin = TOURNAMENT_PDF_MARGIN;
	const pageCount = doc.getNumberOfPages();
	for (let page = 1; page <= pageCount; page += 1) {
		doc.setPage(page);
		doc.setFillColor(255, 255, 255);
		doc.rect(0, pageHeight - 12, pageWidth, 12, "F");
		doc.setDrawColor(...TOURNAMENT_PDF_LINE);
		doc.setLineWidth(0.2);
		doc.line(margin, pageHeight - 10, pageWidth - margin, pageHeight - 10);
		doc.setFont("helvetica", "normal");
		doc.setFontSize(8);
		doc.setTextColor(...TOURNAMENT_PDF_MUTED);
		doc.text(`${page} / ${pageCount}`, pageWidth - margin, pageHeight - 6, {
			align: "right",
		});
	}
}

export function fitTournamentPdfText(
	doc: jsPDF,
	text: string,
	maxWidth: number,
): string {
	if (doc.getTextWidth(text) <= maxWidth) {
		return text;
	}
	let value = text;
	while (value.length > 1 && doc.getTextWidth(`${value}…`) > maxWidth) {
		value = value.slice(0, -1);
	}
	return `${value}…`;
}

function arrayBufferToBase64(buffer: ArrayBuffer): string {
	const bytes = new Uint8Array(buffer);
	let binary = "";
	const chunk = 0x8000;
	for (let index = 0; index < bytes.length; index += chunk) {
		binary += String.fromCharCode(...bytes.subarray(index, index + chunk));
	}
	return btoa(binary);
}
