import { Suspense } from "react";
import JobDetail from "@/components/JobDetail";

type Props = { params: Promise<{ id: string }> };

async function JobLoader({ params }: Props) {
  const { id } = await params;
  return <JobDetail id={id} />;
}

export default function JobPage({ params }: Props) {
  return (
    <Suspense fallback={<p className="text-slate-500">Loading...</p>}>
      <JobLoader params={params} />
    </Suspense>
  );
}
