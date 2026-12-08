import type { Metadata } from "next";
import { AuthCard, ForgotForm } from "@/components/account/auth-forms";

export const metadata: Metadata = { title: "Forgot password", robots: { index: false } };

export default function ForgotPage() {
  return (
    <AuthCard title="Set or reset password" subtitle="We'll email a 6-digit OTP. Enter it here to set a new password — then you can log in.">
      <ForgotForm />
    </AuthCard>
  );
}
