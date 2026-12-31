import { ApiError } from '@/api/ApiError';
import { api } from '@/api/client';
import type { Resource } from '@/api/types';

export interface User {
  id: number;
  name: string;
  email: string;
  roles: ('admin' | 'instructor' | 'student')[];
}

export interface LoginInput {
  email: string;
  password: string;
}

export interface RegisterInput extends LoginInput {
  name: string;
  password_confirmation: string;
}

export function isUnauthenticated(error: unknown): boolean {
  return error instanceof ApiError && error.code === 'unauthenticated';
}

/** The logged-in user, or null for a guest. */
export async function fetchUser(signal?: AbortSignal): Promise<User | null> {
  try {
    const { data } = await api.get<Resource<User>>('/auth/me', { signal });

    return data;
  } catch (error) {
    if (isUnauthenticated(error)) {
      return null;
    }

    throw error;
  }
}

export function login(input: LoginInput): Promise<User> {
  return startSession('/auth/login', input);
}

export function register(input: RegisterInput): Promise<User> {
  return startSession('/auth/register', input);
}

export async function logout(userId: number): Promise<void> {
  try {
    await api.post<undefined>('/auth/logout', { userId });
  } catch (error) {
    const isLoggedOut =
      isUnauthenticated(error) || (await userAfter(error)) === null;

    if (!isLoggedOut) {
      throw error;
    }
  }
}

async function startSession(
  path: '/auth/login' | '/auth/register',
  input: LoginInput | RegisterInput,
): Promise<User> {
  try {
    const { data } = await api.post<Resource<User>>(path, { body: input });

    return data;
  } catch (error) {
    const user = await userAfter(error);

    if (!user) {
      throw error;
    }

    // Another tab can have logged in as someone else in the meantime. The
    // server answers the same when it finds that.
    if (user.email !== input.email.trim().toLowerCase()) {
      throw new ApiError({ code: 'conflict', status: 409, cause: error });
    }

    return user;
  }
}

/**
 * When the answer to a change was lost, the session tells what happened.
 * Undefined means that it is still not known.
 */
async function userAfter(error: unknown): Promise<User | null | undefined> {
  if (!(error instanceof ApiError && error.outcomeUnknown)) {
    return undefined;
  }

  return fetchUser().catch(() => undefined);
}
