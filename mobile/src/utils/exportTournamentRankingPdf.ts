import type { TournamentStanding } from "../models/TournamentStanding";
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

export interface TournamentRankingPdfRow {
	position: string;
	name: string;
	played: string;
	wins: string;
	points: string;
	pointsFor: string;
	pointsAgainst: string;
	difference: string;
	buchholz?: string;
	fineBuchholz?: string;
	qualified: boolean;
}

export interface TournamentRankingPdfGroup {
	title: string | null;
	rows: TournamentRankingPdfRow[];
}

export interface TournamentRankingPdfColumns {
	position: string;
	name: string;
	played: string;
	wins: string;
	points: string;
	pointsFor: string;
	pointsAgainst: string;
	difference: string;
	buchholz?: string;
	fineBuchholz?: string;
}

export interface TournamentRankingPdfOptions {
	swiss?: boolean;
}

function teamRankingPdfCells(
	columns: TournamentRankingPdfColumns,
	row: TournamentRankingPdfRow,
	options: TournamentRankingPdfOptions,
): string[] {
	const buchholz = columns.buchholz !== undefined;
	const cells = [
		row.position,
		row.name,
		row.played,
		...(options.swiss ? [] : [row.wins]),
		row.points,
	];
	if (options.swiss && buchholz) {
		cells.push(row.buchholz ?? "", row.fineBuchholz ?? "");
	}
	cells.push(row.pointsFor, row.pointsAgainst, row.difference);
	if (!options.swiss && buchholz) {
		cells.push(row.buchholz ?? "", row.fineBuchholz ?? "");
	}
	return cells;
}

function teamRankingPdfHead(
	columns: TournamentRankingPdfColumns,
	options: TournamentRankingPdfOptions,
): string[] {
	const buchholz = columns.buchholz !== undefined;
	const head = [
		columns.position,
		columns.name,
		columns.played,
		...(options.swiss ? [] : [columns.wins]),
		columns.points,
	];
	if (options.swiss && buchholz) {
		head.push(columns.buchholz ?? "", columns.fineBuchholz ?? "");
	}
	head.push(columns.pointsFor, columns.pointsAgainst, columns.difference);
	if (!options.swiss && buchholz) {
		head.push(columns.buchholz ?? "", columns.fineBuchholz ?? "");
	}
	return head;
}

export function formatTournamentRankingPdfDiff(value: number): string {
	return value > 0 ? `+${value}` : String(value);
}

export function tournamentRankingPdfRow(
	row: TournamentStanding,
	name: string,
): TournamentRankingPdfRow {
	return {
		position: String(row.position),
		name,
		played: String(row.played),
		wins: String(row.wins),
		points: String(row.points),
		pointsFor: String(row.pointsFor),
		pointsAgainst: String(row.pointsAgainst),
		difference: formatTournamentRankingPdfDiff(row.pointsDifference),
		...(row.buchholz != null
			? {
					buchholz: String(row.buchholz),
					fineBuchholz: String(row.fineBuchholz),
				}
			: {}),
		qualified: row.qualifiedForPlayoffs,
	};
}

export async function buildTournamentRankingPdf(
	tournamentName: string,
	subtitle: string,
	columns: TournamentRankingPdfColumns,
	groups: TournamentRankingPdfGroup[],
	melee: boolean,
	options: TournamentRankingPdfOptions = {},
) {
	const [{ jsPDF }, { default: autoTable }, logo] = await Promise.all([
		import("jspdf"),
		import("jspdf-autotable"),
		loadTournamentPdfLogo(),
	]);
	const doc = new jsPDF({ orientation: "portrait", unit: "mm", format: "a4" });
	const headerHeight = TOURNAMENT_PDF_HEADER_HEIGHT;
	const margin = TOURNAMENT_PDF_MARGIN;
	const head = melee
		? [
				columns.position,
				columns.name,
				columns.played,
				columns.wins,
				columns.pointsFor,
				columns.pointsAgainst,
				columns.difference,
			]
		: teamRankingPdfHead(columns, options);
	const body: (
		| string[]
		| { content: string; colSpan: number; styles: Record<string, unknown> }[]
	)[] = [];
	const bodyRows: (TournamentRankingPdfRow | null)[] = [];
	for (const group of groups) {
		if (group.title) {
			body.push([
				{
					content: group.title,
					colSpan: head.length,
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
		for (const row of group.rows) {
			body.push(
				melee
					? [
							row.position,
							row.name,
							row.played,
							row.wins,
							row.pointsFor,
							row.pointsAgainst,
							row.difference,
						]
					: teamRankingPdfCells(columns, row, options),
			);
			bodyRows.push(row);
		}
	}

	const nameIndex = 1;
	autoTable(doc, {
		startY: headerHeight + 8,
		margin: { top: headerHeight + 8, left: margin, right: margin, bottom: 14 },
		head: [head],
		body,
		styles: {
			font: "helvetica",
			fontSize: 9,
			textColor: TOURNAMENT_PDF_TEXT,
			cellPadding: { top: 2.4, right: 1.6, bottom: 2.4, left: 1.6 },
			overflow: "linebreak",
			valign: "middle",
			halign: "center",
			lineColor: TOURNAMENT_PDF_LINE,
			lineWidth: 0.15,
		},
		headStyles: {
			fillColor: TOURNAMENT_PDF_TABLE_HEAD,
			textColor: 255,
			fontStyle: "bold",
			fontSize: 8,
			halign: "center",
		},
		columnStyles: {
			0: { cellWidth: 12 },
			1: { halign: "left" },
		},
		alternateRowStyles: { fillColor: TOURNAMENT_PDF_ROW_ALT },
		didParseCell: (data) => {
			if (data.section === "head" && data.column.index === nameIndex) {
				data.cell.styles.halign = "left";
				return;
			}
			if (data.section !== "body") {
				return;
			}
			const row = bodyRows[data.row.index];
			if (row?.qualified && data.column.index === nameIndex) {
				data.cell.styles.fontStyle = "bold";
			}
		},
		didDrawPage: () => {
			drawTournamentPdfHeader(doc, tournamentName, subtitle, logo);
		},
	});

	drawTournamentPdfFooters(doc);
	return doc;
}

export async function downloadTournamentRankingPdf(
	fileBaseName: string,
	tournamentName: string,
	subtitle: string,
	columns: TournamentRankingPdfColumns,
	groups: TournamentRankingPdfGroup[],
	melee: boolean,
	options?: TournamentRankingPdfOptions,
): Promise<void> {
	const doc = await buildTournamentRankingPdf(
		tournamentName,
		subtitle,
		columns,
		groups,
		melee,
		options,
	);
	doc.save(`${sanitizeTournamentPdfFileName(fileBaseName, "classement")}.pdf`);
}
