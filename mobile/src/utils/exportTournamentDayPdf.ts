import {
	TOURNAMENT_PDF_HEADER_HEIGHT,
	TOURNAMENT_PDF_LINE,
	TOURNAMENT_PDF_MARGIN,
	TOURNAMENT_PDF_ROW_ALT,
	TOURNAMENT_PDF_SOFT,
	TOURNAMENT_PDF_TABLE_HEAD,
	TOURNAMENT_PDF_TEXT,
	drawTournamentPdfFooters,
	drawTournamentPdfHeader,
	loadTournamentPdfLogo,
	sanitizeTournamentPdfFileName,
} from "./tournamentPdfChrome";

export interface TournamentDayPdfRow {
	lane: number;
	team1: string;
	team2: string;
	score1: number | null;
	score2: number | null;
	wave?: number;
}

export interface TournamentDayPdfColumns {
	lane: string;
	team1: string;
	team2: string;
	score: string;
	wave?: (wave: number) => string;
}

export function formatTournamentDayPdfScore(
	score1: number | null,
	score2: number | null,
): string {
	if (score1 === null && score2 === null) {
		return "";
	}
	return `${score1 ?? "–"} – ${score2 ?? "–"}`;
}

export function sortTournamentDayPdfRows(
	rows: TournamentDayPdfRow[],
): TournamentDayPdfRow[] {
	return [...rows].sort((left, right) => {
		const waveDelta = (left.wave ?? 1) - (right.wave ?? 1);
		if (waveDelta !== 0) {
			return waveDelta;
		}
		return left.lane - right.lane;
	});
}

export async function buildTournamentDayPdf(
	tournamentName: string,
	dayTitle: string,
	columns: TournamentDayPdfColumns,
	rows: TournamentDayPdfRow[],
) {
	const [{ jsPDF }, { default: autoTable }, logo] = await Promise.all([
		import("jspdf"),
		import("jspdf-autotable"),
		loadTournamentPdfLogo(),
	]);
	const doc = new jsPDF({ orientation: "portrait", unit: "mm", format: "a4" });
	const headerHeight = TOURNAMENT_PDF_HEADER_HEIGHT;
	const margin = TOURNAMENT_PDF_MARGIN;
	const sorted = sortTournamentDayPdfRows(rows);
	const hasMultipleWaves = sorted.some((row) => (row.wave ?? 1) > 1);
	const body: (
		| string[]
		| { content: string; colSpan: number; styles: Record<string, unknown> }[]
	)[] = [];
	const bodyRows: (TournamentDayPdfRow | null)[] = [];
	let currentWave = 0;
	for (const row of sorted) {
		const wave = row.wave ?? 1;
		if (hasMultipleWaves && wave !== currentWave) {
			currentWave = wave;
			body.push([
				{
					content: columns.wave?.(wave) ?? String(wave),
					colSpan: 4,
					styles: {
						fillColor: TOURNAMENT_PDF_SOFT,
						textColor: TOURNAMENT_PDF_TEXT,
						fontStyle: "bold",
						halign: "left",
						fontSize: 10,
					},
				},
			]);
			bodyRows.push(null);
		}
		body.push([
			String(row.lane),
			row.team1,
			formatTournamentDayPdfScore(row.score1, row.score2),
			row.team2,
		]);
		bodyRows.push(row);
	}

	autoTable(doc, {
		startY: headerHeight + 8,
		margin: { top: headerHeight + 8, left: margin, right: margin, bottom: 14 },
		head: [[columns.lane, columns.team1, columns.score, columns.team2]],
		body,
		styles: {
			font: "helvetica",
			fontSize: 11,
			textColor: TOURNAMENT_PDF_TEXT,
			cellPadding: { top: 3.6, right: 3, bottom: 3.6, left: 3 },
			overflow: "linebreak",
			valign: "middle",
			lineColor: TOURNAMENT_PDF_LINE,
			lineWidth: 0.15,
		},
		headStyles: {
			fillColor: TOURNAMENT_PDF_TABLE_HEAD,
			textColor: 255,
			fontStyle: "bold",
			fontSize: 10,
			halign: "center",
			cellPadding: { top: 3, right: 3, bottom: 3, left: 3 },
		},
		columnStyles: {
			0: { cellWidth: 22, halign: "center", fontStyle: "bold", fontSize: 12 },
			1: { halign: "left" },
			2: {
				cellWidth: 28,
				halign: "center",
				fontStyle: "bold",
				fontSize: 12,
			},
			3: { halign: "right" },
		},
		alternateRowStyles: { fillColor: TOURNAMENT_PDF_ROW_ALT },
		didParseCell: (data) => {
			if (data.section === "head") {
				if (data.column.index === 1) {
					data.cell.styles.halign = "left";
				}
				if (data.column.index === 3) {
					data.cell.styles.halign = "right";
				}
				return;
			}
			if (data.section !== "body") {
				return;
			}
			const row = bodyRows[data.row.index];
			if (!row) {
				return;
			}
			const { score1, score2 } = row;
			if (score1 === null || score2 === null || score1 === score2) {
				return;
			}
			if (data.column.index === 1 && score1 > score2) {
				data.cell.styles.fontStyle = "bold";
			}
			if (data.column.index === 3 && score2 > score1) {
				data.cell.styles.fontStyle = "bold";
			}
		},
		didDrawPage: () => {
			drawTournamentPdfHeader(doc, tournamentName, dayTitle, logo);
		},
	});

	drawTournamentPdfFooters(doc);
	return doc;
}

export async function downloadTournamentDayPdf(
	fileBaseName: string,
	tournamentName: string,
	dayTitle: string,
	columns: TournamentDayPdfColumns,
	rows: TournamentDayPdfRow[],
): Promise<void> {
	const doc = await buildTournamentDayPdf(
		tournamentName,
		dayTitle,
		columns,
		rows,
	);
	doc.save(`${sanitizeTournamentPdfFileName(fileBaseName, "journee")}.pdf`);
}

export function sanitizeTournamentDayPdfFileName(fileBaseName: string): string {
	return sanitizeTournamentPdfFileName(fileBaseName, "journee");
}
