import AuthGate from "@/components/AuthGate";

/** Every page in this group needs a logged-in user. */
export default function AppLayout({ children }: { children: React.ReactNode }) {
  return <AuthGate>{children}</AuthGate>;
}
