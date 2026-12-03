import { endSession, impersonatedBy } from "@/lib/server/users";

/** Leave "login as store": ends the seller session (only if it was an admin one) and goes back to the stores list. */
export async function POST(req: Request) {
  if (await impersonatedBy()) await endSession();
  return Response.redirect(new URL("/admin/stores", req.url), 303);
}
