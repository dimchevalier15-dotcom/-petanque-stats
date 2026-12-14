export const USER_ROLES = {
  SIMPLE_PLAYER: 'SIMPLE_PLAYER',
  TOURNAMENT_ORGANIZER: 'TOURNAMENT_ORGANIZER',
  MASTER: 'MASTER',
} as const

export type UserRole = (typeof USER_ROLES)[keyof typeof USER_ROLES]

export function userHasMasterAccess(user: { role?: string; isAdmin?: boolean } | null | undefined): boolean {
  return user?.role === USER_ROLES.MASTER || user?.isAdmin === true
}

export function userCanCreateTournaments(user: { role?: string; isAdmin?: boolean } | null | undefined): boolean {
  return userHasMasterAccess(user) || user?.role === USER_ROLES.TOURNAMENT_ORGANIZER
}
