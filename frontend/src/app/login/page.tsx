"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { api, ApiError, setToken, type User } from "@/lib/api";
import { Button, Card } from "@/components/ui";
import { useToast } from "@/components/Toast";

type Mode = "login" | "register";

export default function LoginPage() {
  const router = useRouter();
  const toast = useToast();
  const [mode, setMode] = useState<Mode>("login");
  const [form, setForm] = useState({ name: "", email: "", password: "", password_confirmation: "" });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [loading, setLoading] = useState(false);

  const set = (key: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setForm((f) => ({ ...f, [key]: e.target.value }));

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setLoading(true);
    setErrors({});
    try {
      const body =
        mode === "login"
          ? { email: form.email, password: form.password }
          : form;
      const { user, token } = await api<{ user: User; token: string }>(`/${mode}`, {
        method: "POST",
        body: JSON.stringify(body),
      });
      setToken(token);
      toast.success(mode === "login" ? `Welcome back, ${user.name}!` : `Account created. Welcome, ${user.name}!`);
      router.replace("/");
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setErrors(err.errors);
      toast.error((err as Error).message);
    } finally {
      setLoading(false);
    }
  }

  return (
    <main className="grid min-h-screen place-items-center px-6">
      <div className="w-full max-w-sm space-y-6">
        <div className="text-center">
          <p className="text-2xl font-bold">
            Job<span className="text-emerald-600">Pilot</span>
          </p>
          <p className="text-sm text-slate-600">Your AI job application assistant</p>
        </div>

        <Card>
          <div className="mb-4 flex rounded-lg border border-slate-200 p-0.5 text-sm">
            {(["login", "register"] as const).map((m) => (
              <button
                key={m}
                type="button"
                onClick={() => { setMode(m); setErrors({}); }}
                className={`flex-1 rounded-md px-3 py-1.5 ${mode === m ? "bg-slate-900 text-white" : "text-slate-600"}`}
              >
                {m === "login" ? "Log in" : "Create account"}
              </button>
            ))}
          </div>

          <form onSubmit={submit} className="space-y-3">
            {mode === "register" && (
              <Field label="Name" error={errors.name?.[0]}>
                <input value={form.name} onChange={set("name")} required autoComplete="name" className={inputClass} />
              </Field>
            )}
            <Field label="Email" error={errors.email?.[0]}>
              <input type="email" value={form.email} onChange={set("email")} required autoComplete="email" className={inputClass} />
            </Field>
            <Field label="Password" error={errors.password?.[0]}>
              <input
                type="password"
                value={form.password}
                onChange={set("password")}
                required
                minLength={mode === "register" ? 8 : undefined}
                autoComplete={mode === "login" ? "current-password" : "new-password"}
                className={inputClass}
              />
            </Field>
            {mode === "register" && (
              <Field label="Confirm password">
                <input
                  type="password"
                  value={form.password_confirmation}
                  onChange={set("password_confirmation")}
                  required
                  autoComplete="new-password"
                  className={inputClass}
                />
              </Field>
            )}
            <Button loading={loading} className="w-full">
              {mode === "login" ? "Log in" : "Create account"}
            </Button>
          </form>
        </Card>
      </div>
    </main>
  );
}

const inputClass = "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500";

function Field({ label, error, children }: { label: string; error?: string; children: React.ReactNode }) {
  return (
    <label className="block space-y-1">
      <span className="text-sm font-medium text-slate-700">{label}</span>
      {children}
      {error && <span className="block text-xs text-red-600">{error}</span>}
    </label>
  );
}
