import AsyncStorage from '@react-native-async-storage/async-storage';
import { createContext, useContext, useEffect, useMemo, useState, type PropsWithChildren } from 'react';
import { Alert } from 'react-native';

import { ApiError, api, setAccessToken, type ApiUser } from '@/services/api';

export type UserRole = 'mother' | 'doctor' | 'chw';

export type AppUser = {
  id: number;
  username: string;
  email: string;
  name: string;
  role: UserRole;
  firstName: string;
  lastName: string;
  phone: string;
  webRoleId: number;
  facilityId: number | null;
  motherId: number | null;
  preferredLanguage: string;
};

const TOKEN_KEY = 'mcare_token_v2';
const USER_KEY = 'mcare_user_v2';

type AuthContextValue = {
  user: AppUser | null;
  isLoading: boolean;
  signIn: (identifier: string, password: string) => Promise<AppUser>;
  signOut: () => void;
};

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: PropsWithChildren) {
  const [user, setUser] = useState<AppUser | null>(null);
  const [isLoading, setIsLoading] = useState(true);

  // Restore session on app start — try to refresh (extends expiry 30 days)
  useEffect(() => {
    AsyncStorage.multiGet([TOKEN_KEY, USER_KEY])
      .then(([[, token], [, userJson]]) => {
        if (token && userJson) {
          setAccessToken(token);
          return api.refreshSession()
            .then(({ user: currentUser }) => {
              const restoredUser = toAppUser(currentUser);
              setUser(restoredUser);
              return AsyncStorage.setItem(USER_KEY, JSON.stringify(restoredUser));
            })
            .catch(async (error: unknown) => {
              if (error instanceof ApiError && [401, 403].includes(error.status)) {
                // Token truly revoked/invalid — clear and show login
                setAccessToken(null);
                setUser(null);
                await AsyncStorage.multiRemove([TOKEN_KEY, USER_KEY]);
                return;
              }
              // Network error — use cached user so app still works offline
              try {
                const cachedUser = JSON.parse(userJson) as ApiUser;
                if (cachedUser && typeof cachedUser.id === 'number' && cachedUser.role) {
                  setUser(toAppUser(cachedUser));
                }
              } catch {
                setUser(null);
              }
            });
        }
        return undefined;
      })
      .catch(() => undefined)
      .finally(() => setIsLoading(false));
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      isLoading,
      signIn: async (identifier, password) => {
        const response = await api.signIn(identifier, password);
        const signedInUser = toAppUser(response.user);
        setAccessToken(response.token);
        setUser(signedInUser);
        await AsyncStorage.multiSet([
          [TOKEN_KEY, response.token],
          [USER_KEY, JSON.stringify(signedInUser)],
        ]);
        return signedInUser;
      },
      signOut: () => {
        void api.signOut().catch((error: unknown) => {
          Alert.alert(
            'Could not revoke the server session',
            error instanceof Error ? error.message : 'The mobile session could not be revoked.',
          );
        });
        setAccessToken(null);
        setUser(null);
        void AsyncStorage.multiRemove([TOKEN_KEY, USER_KEY]).catch((error: unknown) => {
          Alert.alert(
            'Could not clear the saved session',
            error instanceof Error ? error.message : 'Please restart the app and sign in again.',
          );
        });
      },
    }),
    [user, isLoading],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

function toAppUser(user: ApiUser): AppUser {
  return {
    id: user.id,
    username: user.username,
    email: user.email,
    name: user.name,
    role: user.role,
    firstName: user.firstName,
    lastName: user.lastName,
    phone: user.phone,
    webRoleId: user.webRoleId,
    facilityId: user.facilityId,
    motherId: user.motherId,
    preferredLanguage: user.preferredLanguage,
  };
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used within AuthProvider');
  return context;
}
