"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useState, type ReactNode } from "react";
import { api, getToken, setToken, UNAUTHORIZED_EVENT, type User } from "@/lib/api";

const UserContext = createContext<User | null>(null);

export function useUser(): User | null {
  return useContext(UserContext);
}

/** Shows the app only to a logged-in user; everyone else is sent to /login. */
export default function AuthGate({ children }: { children: ReactNode }) {
  const router = useRouter();
  const [user, setUser] = useState<User | null>(null);

  useEffect(() => {
    const toLogin = () => router.replace("/login");

    if (!getToken()) {
      toLogin();
      return;
    }

    let active = true;
    api<User>("/me")
      .then((u) => active && setUser(u))
      .catch(() => active && toLogin());

    window.addEventListener(UNAUTHORIZED_EVENT, toLogin);
    return () => {
      active = false;
      window.removeEventListener(UNAUTHORIZED_EVENT, toLogin);
    };
  }, [router]);

  async function logout() {
    await api("/logout", { method: "POST" }).catch(() => undefined);
    setToken(null);
    router.replace("/login");
  }

  // {children} is always rendered (Next.js needs every segment for instant navigation);
  // it stays hidden behind a spinner until we know who the user is.
  return (
    <UserContext.Provider value={user}>
      <header className="border-b border-slate-200 bg-white">
        <nav className="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
          <Link href="/" className="text-lg font-bold">
            Job<span className="text-emerald-600">Pilot</span>
            <span className="ml-2 rounded bg-emerald-50 px-1.5 py-0.5 text-xs font-medium text-emerald-700">AI</span>
          </Link>
          {user && (
            <div className="flex items-center gap-6 text-sm font-medium text-slate-600">
              <Link href="/" className="hover:text-slate-900">Dashboard</Link>
              <Link href="/resume" className="hover:text-slate-900">My Resume</Link>
              <span className="hidden text-slate-400 sm:inline">{user.name}</span>
              <button onClick={logout} className="hover:text-slate-900">Log out</button>
            </div>
          )}
        </nav>
      </header>
      {!user && (
        <div className="grid min-h-[60vh] place-items-center" aria-label="Loading">
          <span className="h-6 w-6 animate-spin rounded-full border-2 border-emerald-600 border-t-transparent" />
        </div>
      )}
      <main className={`mx-auto max-w-6xl px-6 py-8 ${user ? "" : "hidden"}`}>{children}</main>
    </UserContext.Provider>
  );
}
