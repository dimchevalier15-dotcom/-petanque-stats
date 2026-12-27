import { computed } from "vue";
import { useAuthStore } from "../stores/auth";
import { useImpersonationStore } from "../stores/impersonation";

/** The player the app is currently acting for. */
export function useOwnPlayerId() {
	const auth = useAuthStore();
	const impersonation = useImpersonationStore();

	return computed(() => impersonation.player?.id ?? auth.user?.playerId ?? null);
}
