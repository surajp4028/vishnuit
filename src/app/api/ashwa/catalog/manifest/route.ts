import { manifestJson } from "@/lib/server/ashwa-catalog";

export const dynamic = "force-dynamic";

export async function GET(req: Request) {
  const body = await manifestJson(req);
  return Response.json(body, {
    headers: { "Cache-Control": "public, max-age=60" },
  });
}
