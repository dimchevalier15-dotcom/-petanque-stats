import { createRouter, createWebHistory } from "vue-router";
import type { RouteRecordRaw } from "vue-router";
import {
	userIsClubCoach,
	userIsSelectionGlobaleCoach,
} from "../composables/useIsCoach";
import { userHasMasterAccess } from "../models/UserRole";
import { useAuthStore } from "../stores/auth";
import { useGuestStore } from "../stores/guest";
import AccountSettingsView from "../views/AccountSettingsView.vue";
import AddPlayerView from "../views/AddPlayerView.vue";
import DeleteAccountView from "../views/DeleteAccountView.vue";
import ForgotPasswordView from "../views/ForgotPasswordView.vue";
import GuidelinessView from "../views/GuidelinessView.vue";
import HomeView from "../views/HomeView.vue";
import LegalNoticeView from "../views/LegalNoticeView.vue";
import LoginView from "../views/LoginView.vue";
import MatchHistoryView from "../views/MatchHistoryView.vue";
import MyStatsView from "../views/MyStatsView.vue";
import NewMatchView from "../views/NewMatchView.vue";
import PrivacyView from "../views/PrivacyView.vue";
import RegisterView from "../views/RegisterView.vue";
import ResetPasswordView from "../views/ResetPasswordView.vue";
import ShootingHomeView from "../views/ShootingHomeView.vue";
import TermsView from "../views/TermsView.vue";
import TrainingBoulesView from "../views/TrainingBoulesView.vue";
import TrainingHomeView from "../views/TrainingHomeView.vue";
import {
	GUEST_ONLY_ROUTE_NAMES,
	LEGAL_PATHS,
	PUBLIC_ROUTE_NAMES,
} from "./publicRoutes";

const routes: RouteRecordRaw[] = [
	{ path: "/", redirect: { name: "home" } },
	{
		path: "/home",
		name: "home",
		component: HomeView,
		meta: { layout: "main" },
	},
	{
		path: "/login",
		name: "login",
		component: LoginView,
		meta: { layout: "auth" },
	},
	{
		path: "/register",
		name: "register",
		component: RegisterView,
		meta: { layout: "auth" },
	},
	{
		path: "/forgot-password",
		name: "forgotPassword",
		component: ForgotPasswordView,
		meta: { layout: "auth" },
	},
	{
		path: "/reset-password",
		name: "resetPassword",
		component: ResetPasswordView,
		meta: { layout: "auth" },
	},
	{
		path: LEGAL_PATHS.privacy,
		name: "privacy",
		component: PrivacyView,
		meta: { layout: "focus" },
	},
	{
		path: LEGAL_PATHS.terms,
		name: "terms",
		component: TermsView,
		meta: { layout: "focus" },
	},
	{
		path: LEGAL_PATHS.legal,
		name: "legal",
		component: LegalNoticeView,
		meta: { layout: "focus" },
	},
	{
		path: LEGAL_PATHS.deleteAccount,
		name: "deleteAccount",
		component: DeleteAccountView,
		meta: { layout: "focus" },
	},
	{
		path: "/settings",
		name: "settings",
		component: AccountSettingsView,
		meta: { layout: "main" },
	},
	{
		path: "/admin",
		name: "adminHome",
		component: () => import("../views/AdminHomeView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/impersonate",
		name: "adminImpersonate",
		component: () => import("../views/AdminImpersonateView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/competitions",
		name: "adminCompetitions",
		component: () => import("../views/AdminCompetitionsView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/clubs",
		name: "adminClubs",
		component: () => import("../views/AdminClubsView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/coach",
		name: "adminCoach",
		component: () => import("../views/AdminCoachView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/selections-globales",
		name: "adminSelectionGlobales",
		component: () => import("../views/AdminSelectionGlobalesView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/merge-players",
		name: "adminMergePlayers",
		component: () => import("../views/AdminMergePlayersView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/admin/tournament-admins",
		name: "adminTournamentAdmins",
		component: () => import("../views/AdminTournamentAdminsView.vue"),
		meta: { layout: "main", requiresAdmin: true },
	},
	{
		path: "/coach",
		name: "coachPlayers",
		component: () => import("../views/CoachPlayersView.vue"),
		meta: { layout: "focus", requiresClubCoach: true, coachSpace: "club" },
	},
	{
		path: "/coach/players/:id",
		name: "coachPlayer",
		component: () => import("../views/CoachPlayerDetailView.vue"),
		meta: { layout: "focus", requiresClubCoach: true, coachSpace: "club" },
	},
	{
		path: "/coach/players/:id/history",
		name: "coachPlayerHistory",
		component: () => import("../views/CoachPlayerHistoryView.vue"),
		meta: { layout: "focus", requiresClubCoach: true, coachSpace: "club" },
	},
	{
		path: "/selection-globale",
		name: "selectionGlobaleHub",
		component: () => import("../views/SelectionGlobaleHubView.vue"),
		meta: { layout: "main", requiresSelectionGlobaleCoach: true },
	},
	{
		path: "/selection-globale/:selectionId/players",
		name: "selectionGlobalePlayers",
		component: () => import("../views/CoachPlayersView.vue"),
		meta: {
			layout: "main",
			requiresSelectionGlobaleCoach: true,
			coachSpace: "selection",
		},
	},
	{
		path: "/selection-globale/:selectionId/players/:id",
		name: "selectionGlobalePlayer",
		component: () => import("../views/CoachPlayerDetailView.vue"),
		meta: {
			layout: "focus",
			requiresSelectionGlobaleCoach: true,
			coachSpace: "selection",
		},
	},
	{
		path: "/selection-globale/:selectionId/players/:id/history",
		name: "selectionGlobalePlayerHistory",
		component: () => import("../views/CoachPlayerHistoryView.vue"),
		meta: {
			layout: "focus",
			requiresSelectionGlobaleCoach: true,
			coachSpace: "selection",
		},
	},
	{
		path: "/match/new",
		name: "newMatch",
		component: NewMatchView,
		meta: { layout: "main" },
	},
	{
		path: "/players/new",
		name: "addPlayer",
		component: AddPlayerView,
		meta: { layout: "focus" },
	},
	{
		path: "/players/:id(\\d+)/tournaments",
		name: "playerRecord",
		component: () => import("../views/PlayerRecordView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/matches/history",
		name: "matchHistory",
		component: MatchHistoryView,
		meta: { layout: "main" },
	},
	{
		path: "/matches/pending-validation",
		name: "pendingValidation",
		component: () => import("../views/PendingValidationView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/matches/guidelines",
		name: "guidelines",
		component: GuidelinessView,
		meta: { layout: "main" },
	},
	{
		path: "/matches/:id/score",
		name: "matchScore",
		component: () => import("../views/MatchPlayView.vue"),
		meta: { layout: "play" },
	},
	{
		path: "/matches/:id/players",
		name: "matchPlayers",
		component: () => import("../views/MatchPlayersView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/live/:uuid/overlay",
		name: "liveMatchOverlay",
		component: () => import("../views/LiveMatchOverlayView.vue"),
		meta: { layout: "overlay" },
	},
	{
		path: "/live/:uuid",
		name: "liveMatch",
		component: () => import("../views/LiveMatchView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/recap/:uuid",
		name: "sharedMatchSummary",
		component: () => import("../views/SharedMatchSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/matches/:id/summary",
		name: "matchSummary",
		component: () => import("../views/MatchSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/matches/:id/guest-summary",
		name: "guestMatchSummary",
		component: () => import("../views/GuestMatchSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/guest/save-match",
		name: "guestMatchSave",
		component: () => import("../views/GuestMatchSaveView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/matches/:id/context",
		name: "matchContext",
		component: () => import("../views/MatchContextView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/stats",
		name: "myStats",
		component: MyStatsView,
		meta: { layout: "main" },
	},
	{
		path: "/tournaments",
		name: "tournaments",
		component: () => import("../views/TournamentsView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/tournaments/new",
		name: "tournamentCreate",
		component: () => import("../views/TournamentCreateView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/tournaments/p/:uuid",
		name: "publicTournament",
		component: () => import("../views/TournamentPublicView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/tournament-days",
		name: "tournamentDayChoice",
		component: () => import("../views/TournamentDayChoiceView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/tournaments/:id/day",
		name: "tournamentPlayerDay",
		component: () => import("../views/TournamentPlayerDayView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/tournaments/:id",
		name: "tournamentDetail",
		component: () => import("../views/TournamentDetailView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/shooting",
		name: "shootingHome",
		component: ShootingHomeView,
		meta: { layout: "main" },
	},
	{
		path: "/shooting/stats",
		name: "shootingStats",
		component: () => import("../views/ShootingStatsView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/shooting/:id",
		name: "shootingSession",
		component: () => import("../views/ShootingSessionView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/shooting/:id/summary",
		name: "shootingSessionSummary",
		component: () => import("../views/ShootingSessionSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/shooting/:id/context",
		name: "shootingSessionContext",
		component: () => import("../views/ShootingSessionContextView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/training",
		name: "trainingHome",
		component: TrainingHomeView,
		meta: { layout: "main" },
	},
	{
		path: "/training/boules",
		name: "trainingBoules",
		component: TrainingBoulesView,
		meta: { layout: "main" },
	},
	{
		path: "/training/point-precision",
		name: "trainingPointPrecision",
		component: () => import("../views/PointingHomeView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/point-precision/stats",
		name: "pointingStats",
		component: () => import("../views/PointingStatsView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/point-precision/rules",
		name: "pointingRules",
		component: () => import("../views/PointingRulesView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/point-precision/:id/context",
		name: "pointingSessionContext",
		component: () => import("../views/PointingSessionContextView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/training/point-precision/:id",
		name: "pointingSession",
		component: () => import("../views/PointingSessionView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/point-precision/:id/summary",
		name: "pointingSessionSummary",
		component: () => import("../views/PointingSessionSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/training/tir-sautee",
		name: "jumpShotHome",
		component: () => import("../views/JumpShotHomeView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/tir-sautee/stats",
		name: "jumpShotStats",
		component: () => import("../views/JumpShotStatsView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/tir-sautee/rules",
		name: "jumpShotRules",
		component: () => import("../views/JumpShotRulesView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/tir-sautee/:id/summary",
		name: "jumpShotSessionSummary",
		component: () => import("../views/JumpShotSessionSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/training/tir-sautee/:id/victory",
		name: "jumpShotVictory",
		component: () => import("../views/JumpShotVictoryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/training/tir-sautee/:id",
		name: "jumpShotSession",
		component: () => import("../views/JumpShotSessionView.vue"),
		meta: { layout: "play" },
	},
	{
		path: "/training/ronds",
		name: "ringsHome",
		component: () => import("../views/RingsHomeView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds/stats",
		name: "ringsStats",
		component: () => import("../views/RingsStatsView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds/rules",
		name: "ringsRules",
		component: () => import("../views/RingsRulesView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds/:id/summary",
		name: "ringsSessionSummary",
		component: () => import("../views/RingsSessionSummaryView.vue"),
		meta: { layout: "focus" },
	},
	{
		path: "/training/ronds/:id",
		name: "ringsSession",
		component: () => import("../views/RingsSessionView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds-tir",
		name: "ringsShootingHome",
		component: () => import("../views/RingsHomeView.vue"),
		props: { mode: "shooting" },
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds-tir/stats",
		name: "ringsShootingStats",
		component: () => import("../views/RingsStatsView.vue"),
		props: { mode: "shooting" },
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds-tir/rules",
		name: "ringsShootingRules",
		component: () => import("../views/RingsShootingRulesView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/ronds-tir/:id/summary",
		name: "ringsShootingSessionSummary",
		component: () => import("../views/RingsSessionSummaryView.vue"),
		props: { mode: "shooting" },
		meta: { layout: "focus" },
	},
	{
		path: "/training/ronds-tir/:id",
		name: "ringsShootingSession",
		component: () => import("../views/RingsSessionView.vue"),
		props: { mode: "shooting" },
		meta: { layout: "main" },
	},
	{
		path: "/training/stats",
		name: "trainingStats",
		component: () => import("../views/TrainingStatsView.vue"),
		meta: { layout: "main" },
	},
	{
		path: "/training/:id",
		name: "trainingSession",
		component: () => import("../views/TrainingSessionView.vue"),
		meta: { layout: "play" },
	},
	{
		path: "/training/:id/summary",
		name: "trainingSessionSummary",
		component: () => import("../views/TrainingSessionSummaryView.vue"),
		meta: { layout: "focus" },
	},
];

const router = createRouter({
	history: createWebHistory(),
	routes,
});

const publicRouteNames = new Set<string>(PUBLIC_ROUTE_NAMES);
const guestOnlyRouteNames = new Set<string>(GUEST_ONLY_ROUTE_NAMES);

router.beforeEach(async (to) => {
	const isPublic = to.name && publicRouteNames.has(String(to.name));
	const isGuestOnly = to.name && guestOnlyRouteNames.has(String(to.name));
	const token = localStorage.getItem("auth_token");
	const guest = useGuestStore();

	if (!token && !isPublic) {
		return { name: "login" };
	}
	if (token && isGuestOnly) {
		return { name: "home" };
	}
	if (token && guest.isGuestSession) {
		guest.leaveGuestMode();
	}
	if (to.meta.requiresAdmin) {
		const auth = useAuthStore();
		if (!auth.user && token) {
			await auth.initFromStorage();
		}
		if (!userHasMasterAccess(auth.user)) {
			return { name: "home" };
		}
	}
	if (to.meta.requiresClubCoach) {
		const auth = useAuthStore();
		if (!auth.user && token) {
			await auth.initFromStorage();
		}
		if (!userIsClubCoach(auth.user)) {
			return { name: "home" };
		}
	}
	if (to.meta.requiresSelectionGlobaleCoach) {
		const auth = useAuthStore();
		if (!auth.user && token) {
			await auth.initFromStorage();
		}
		if (!userIsSelectionGlobaleCoach(auth.user)) {
			return { name: "home" };
		}
	}
	return true;
});

export default router;
