import type { TournamentDay, TournamentMatch } from "../models/TournamentDay";
import type { TournamentMatchSide } from "../models/TournamentDay";
import type { TournamentTeam } from "../models/TournamentTeam";
import {
	type BracketNode,
	type BracketSection,
	buildBrackets,
	winnerTeamId,
} from "./tournamentBracket";
import {
	TOURNAMENT_PDF_HEADER_HEIGHT,
	TOURNAMENT_PDF_LINE,
	TOURNAMENT_PDF_MARGIN,
	TOURNAMENT_PDF_MUTED,
	TOURNAMENT_PDF_TABLE_HEAD,
	TOURNAMENT_PDF_TEXT,
	drawTournamentPdfFooters,
	drawTournamentPdfHeader,
	fitTournamentPdfText,
	loadTournamentPdfLogo,
	sanitizeTournamentPdfFileName,
} from "./tournamentPdfChrome";

export interface TournamentBracketPdfNode {
	team1: string;
	team2: string;
	score1: string;
	score2: string;
	winner: 1 | 2 | null;
	feeders: number[];
}

export interface TournamentBracketPdfColumn {
	title: string;
	nodes: TournamentBracketPdfNode[];
}

export interface TournamentBracketPdfSection {
	title: string;
	columns: TournamentBracketPdfColumn[];
	thirdPlace: TournamentBracketPdfNode | null;
}

export interface TournamentBracketPdfLabels {
	exempt: string;
	pending: string;
	thirdPlace: string;
	sectionTitle: (section: BracketSection) => string;
	columnTitle: (section: BracketSection, index: number) => string;
}

export function buildTournamentBracketPdfSections(
	system: string,
	days: TournamentDay[],
	teams: TournamentTeam[],
	labels: TournamentBracketPdfLabels,
	translate: (key: string, params?: Record<string, unknown>) => string,
): TournamentBracketPdfSection[] {
	return buildBrackets(system, days).map((section) => ({
		title: labels.sectionTitle(section),
		columns: section.columns.map((column, index) => ({
			title: labels.columnTitle(section, index),
			nodes: column.map((node) =>
				bracketPdfNode(node, teams, labels, translate),
			),
		})),
		thirdPlace: section.thirdPlace
			? matchPdfNode(section.thirdPlace, teams, labels, translate)
			: null,
	}));
}

export async function buildTournamentBracketPdf(
	tournamentName: string,
	subtitle: string,
	sections: TournamentBracketPdfSection[],
	thirdPlaceLabel: string,
) {
	const [{ jsPDF }, logo] = await Promise.all([
		import("jspdf"),
		loadTournamentPdfLogo(),
	]);
	const doc = new jsPDF({ orientation: "landscape", unit: "mm", format: "a4" });
	const pageWidth = doc.internal.pageSize.getWidth();
	const pageHeight = doc.internal.pageSize.getHeight();
	const margin = TOURNAMENT_PDF_MARGIN;
	const headerHeight = TOURNAMENT_PDF_HEADER_HEIGHT;
	const contentTop = headerHeight + 8;
	const contentBottom = pageHeight - 14;

	sections.forEach((section, sectionIndex) => {
		if (sectionIndex > 0) {
			doc.addPage();
		}
		drawTournamentPdfHeader(doc, tournamentName, subtitle, logo);
		drawBracketSection(
			doc,
			section,
			thirdPlaceLabel,
			margin,
			contentTop,
			pageWidth - margin * 2,
			contentBottom - contentTop,
		);
	});

	if (sections.length === 0) {
		drawTournamentPdfHeader(doc, tournamentName, subtitle, logo);
	}

	drawTournamentPdfFooters(doc);
	return doc;
}

export async function downloadTournamentBracketPdf(
	fileBaseName: string,
	tournamentName: string,
	subtitle: string,
	sections: TournamentBracketPdfSection[],
	thirdPlaceLabel: string,
): Promise<void> {
	const doc = await buildTournamentBracketPdf(
		tournamentName,
		subtitle,
		sections,
		thirdPlaceLabel,
	);
	doc.save(`${sanitizeTournamentPdfFileName(fileBaseName, "tableau")}.pdf`);
}

function bracketPdfNode(
	node: BracketNode,
	teams: TournamentTeam[],
	labels: TournamentBracketPdfLabels,
	translate: (key: string, params?: Record<string, unknown>) => string,
): TournamentBracketPdfNode {
	if (node.bye) {
		return {
			team1: teamName(node.teamIds[0] ?? null, teams) || labels.pending,
			team2: labels.exempt,
			score1: "",
			score2: "",
			winner: 1,
			feeders: node.feeders,
		};
	}
	if (node.match) {
		return {
			...matchPdfNode(node.match, teams, labels, translate),
			feeders: node.feeders,
		};
	}
	const winner = winnerTeamId(node);
	return {
		team1: teamName(node.teamIds[0] ?? null, teams) || labels.pending,
		team2: teamName(node.teamIds[1] ?? null, teams) || labels.pending,
		score1: "",
		score2: "",
		winner: winner === null ? null : winner === node.teamIds[0] ? 1 : 2,
		feeders: node.feeders,
	};
}

function matchPdfNode(
	match: TournamentMatch,
	teams: TournamentTeam[],
	labels: TournamentBracketPdfLabels,
	translate: (key: string, params?: Record<string, unknown>) => string,
): TournamentBracketPdfNode {
	const winner =
		match.status === "finished" && match.score1 !== match.score2
			? (match.score1 ?? 0) > (match.score2 ?? 0)
				? 1
				: 2
			: null;
	return {
		team1: sidePdfName(match.team1, teams, labels, translate),
		team2: sidePdfName(match.team2, teams, labels, translate),
		score1: match.score1 === null ? "" : String(match.score1),
		score2: match.score2 === null ? "" : String(match.score2),
		winner,
		feeders: [],
	};
}

function sidePdfName(
	side: TournamentMatchSide,
	teams: TournamentTeam[],
	labels: TournamentBracketPdfLabels,
	translate: (key: string, params?: Record<string, unknown>) => string,
): string {
	if (side.name) {
		return side.name;
	}
	if (side.pendingWinnerOfRound) {
		return translate("tournaments.matches.pending", {
			round: translate(
				`tournaments.matches.rounds.${side.pendingWinnerOfRound}`,
			),
			slot: side.pendingWinnerOfSlot ?? "",
		});
	}
	return teamName(side.teamId, teams) || labels.pending;
}

function teamName(teamId: number | null, teams: TournamentTeam[]): string {
	if (teamId === null) {
		return "";
	}
	return teams.find((team) => team.id === teamId)?.name ?? "";
}

function drawBracketSection(
	doc: import("jspdf").jsPDF,
	section: TournamentBracketPdfSection,
	thirdPlaceLabel: string,
	left: number,
	top: number,
	width: number,
	height: number,
): void {
	const showSectionTitle = section.title !== "";
	const titleHeight = showSectionTitle ? 7 : 0;
	const thirdHeight = section.thirdPlace ? 24 : 0;
	if (showSectionTitle) {
		doc.setFont("helvetica", "bold");
		doc.setFontSize(11);
		doc.setTextColor(...TOURNAMENT_PDF_TEXT);
		doc.text(section.title, left, top + 4);
	}

	const columns = section.columns;
	if (columns.length === 0) {
		return;
	}
	const columnTitleHeight = 6;
	const gapX = 7;
	const gapY = 2.4;
	const areaTop = top + titleHeight + columnTitleHeight;
	const areaHeight = height - titleHeight - columnTitleHeight - thirdHeight;
	const columnWidth = Math.min(
		64,
		(width - gapX * (columns.length - 1)) / columns.length,
	);
	const bracketWidth =
		columns.length * columnWidth + gapX * (columns.length - 1);
	const bracketLeft = left + Math.max(0, (width - bracketWidth) / 2);
	const maxNodes = Math.max(...columns.map((column) => column.nodes.length), 1);
	const nodeHeight = Math.min(
		20,
		(areaHeight - gapY * (maxNodes - 1)) / maxNodes,
	);
	const tops = layoutTops(columns, nodeHeight, gapY);
	const contentHeight =
		Math.max(0, ...tops.flat().map((value) => value + nodeHeight)) ||
		nodeHeight;
	const offsetY = areaTop + Math.max(0, (areaHeight - contentHeight) / 2);

	columns.forEach((column, columnIndex) => {
		const x = bracketLeft + columnIndex * (columnWidth + gapX);
		doc.setFont("helvetica", "bold");
		doc.setFontSize(7);
		doc.setTextColor(...TOURNAMENT_PDF_MUTED);
		doc.text(column.title.toUpperCase(), x + columnWidth / 2, offsetY - 2.4, {
			align: "center",
		});
		column.nodes.forEach((node, nodeIndex) => {
			const y = offsetY + (tops[columnIndex]?.[nodeIndex] ?? 0);
			drawBracketNode(doc, node, x, y, columnWidth, nodeHeight);
			for (const feeder of node.feeders) {
				const previousTop = tops[columnIndex - 1]?.[feeder];
				if (previousTop === undefined) {
					continue;
				}
				const startX = x - gapX;
				const startY = offsetY + previousTop + nodeHeight / 2;
				const endX = x;
				const endY = y + nodeHeight / 2;
				const midX = startX + gapX / 2;
				doc.setDrawColor(...TOURNAMENT_PDF_MUTED);
				doc.setLineWidth(0.25);
				doc.line(startX, startY, midX, startY);
				doc.line(midX, startY, midX, endY);
				doc.line(midX, endY, endX, endY);
			}
		});
	});

	if (section.thirdPlace) {
		const y = top + height - 18;
		doc.setFont("helvetica", "bold");
		doc.setFontSize(7);
		doc.setTextColor(...TOURNAMENT_PDF_MUTED);
		doc.text(thirdPlaceLabel.toUpperCase(), bracketLeft, y);
		drawBracketNode(
			doc,
			section.thirdPlace,
			bracketLeft,
			y + 2,
			columnWidth,
			14,
		);
	}
}

function layoutTops(
	columns: TournamentBracketPdfColumn[],
	nodeHeight: number,
	gapY: number,
): number[][] {
	const tops: number[][] = [];
	for (const column of columns) {
		const previous = tops[tops.length - 1];
		tops.push(
			column.nodes.map((node, index) =>
				previous && node.feeders.length > 0
					? node.feeders.reduce(
							(sum, feeder) => sum + (previous[feeder] ?? 0),
							0,
						) / node.feeders.length
					: index * (nodeHeight + gapY),
			),
		);
	}
	return tops;
}

function drawBracketNode(
	doc: import("jspdf").jsPDF,
	node: TournamentBracketPdfNode,
	x: number,
	y: number,
	width: number,
	height: number,
): void {
	doc.setDrawColor(...TOURNAMENT_PDF_LINE);
	doc.setFillColor(255, 255, 255);
	doc.setLineWidth(0.3);
	doc.roundedRect(x, y, width, height, 1.2, 1.2, "FD");
	doc.setDrawColor(...TOURNAMENT_PDF_LINE);
	doc.line(x, y + height / 2, x + width, y + height / 2);

	drawBracketSide(
		doc,
		node.team1,
		node.score1,
		node.winner === 1,
		x,
		y,
		width,
		height / 2,
	);
	drawBracketSide(
		doc,
		node.team2,
		node.score2,
		node.winner === 2,
		x,
		y + height / 2,
		width,
		height / 2,
	);
}

function drawBracketSide(
	doc: import("jspdf").jsPDF,
	name: string,
	score: string,
	winner: boolean,
	x: number,
	y: number,
	width: number,
	height: number,
): void {
	if (winner) {
		doc.setFillColor(...TOURNAMENT_PDF_TABLE_HEAD);
		doc.rect(x, y, 1.1, height, "F");
	}
	const fontSize = Math.max(6, Math.min(8.5, height * 0.55));
	doc.setFont("helvetica", winner ? "bold" : "normal");
	doc.setFontSize(fontSize);
	doc.setTextColor(...(winner ? TOURNAMENT_PDF_TEXT : TOURNAMENT_PDF_MUTED));
	const scoreWidth = score === "" ? 0 : 8;
	const label = fitTournamentPdfText(doc, name, width - 4 - scoreWidth);
	doc.text(label, x + 2.4, y + height / 2 + fontSize * 0.12);
	if (score !== "") {
		doc.setFont("helvetica", "bold");
		doc.setTextColor(...TOURNAMENT_PDF_TEXT);
		doc.text(score, x + width - 2, y + height / 2 + fontSize * 0.12, {
			align: "right",
		});
	}
}
