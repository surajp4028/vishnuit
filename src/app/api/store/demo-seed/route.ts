import { requireStoreApi } from "@/lib/server/store-auth";
import { DEMO_SEED_STEPS, runDemoSeedStep, type DemoSeedStep } from "@/lib/server/demo-seed";

export const maxDuration = 120;

/** Step-wise demo catalog import (Ashwa parity). POST { step, forceImages? }. */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;

  const b = (await req.json().catch(() => ({}))) as { step?: unknown; forceImages?: unknown };
  const step = String(b.step ?? "");
  if (!(DEMO_SEED_STEPS as readonly string[]).includes(step)) {
    return Response.json({ ok: false, error: "Unknown demo seed step." }, { status: 422 });
  }

  try {
    const result = await runDemoSeedStep(a.store, step as DemoSeedStep, Boolean(b.forceImages));
    if (!result.ok) {
      return Response.json({ ...result, error: result.error || result.message || "Import failed." }, { status: 500 });
    }
    return Response.json(result);
  } catch (e) {
    console.error("[demo-seed]", e);
    return Response.json({ ok: false, error: (e as Error).message || "Import failed." }, { status: 500 });
  }
}
