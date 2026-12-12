import { Head, Link, useForm, usePage } from "@inertiajs/react";
import {
  AuthHeading,
  PasswordField,
  SubmitButton,
} from "../../../components/AuthParts";
import { login } from "@/routes/liggo-id";
import { accept } from "@/routes/liggo-id/invitation";
import { liggoIdOptions } from "../../../options";

interface AcceptInvitationProps {
  token: string;
  /** O convite do link, quando ele vale. */
  invitation: {
    firstName: string;
    email: string;
    accountName: string;
    needsPassword: boolean;
  } | null;
  /** Já entrou no produto neste navegador. */
  signedIn: boolean;
  /** Início do produto (config liggo-id.home_route). */
  homeUrl: string;
  /** Por que o link não abre (usado, cancelado, vencido, conta suspensa ou Liggo ID fora do ar). */
  problem: { title: string; message: string } | null;
}

/**
 * Aceite do convite pelo link do e-mail. Quem ainda não tem login cria a senha, que vale em todos os produtos Liggo;
 * quem já tem só aceita. Só o botão aceita, para leitores automáticos de link não aceitarem sozinhos.
 */
export default function AcceptInvitation({
  token,
  invitation,
  signedIn,
  homeUrl,
  problem,
}: AcceptInvitationProps) {
  const form = useForm({ password: "", password_confirmation: "" });
  const passwordError = usePage().props.errors.password;
  const productName = liggoIdOptions().productName;
  const back = signedIn ? (
    <Link
      className="mt-5 inline-block text-[14px] font-semibold text-car"
      href={homeUrl}
    >
      Voltar para o {productName}
    </Link>
  ) : (
    <Link
      className="mt-5 inline-block text-[14px] font-semibold text-car"
      href={login()}
    >
      Ir para o login
    </Link>
  );

  if (!invitation) {
    return (
      <>
        <Head title={problem?.title ?? "Convite inválido"} />
        <AuthHeading title={problem?.title ?? "Convite inválido"}>
          {problem?.message}
        </AuthHeading>
        {back}
      </>
    );
  }

  const submit = () =>
    form.submit(accept(token), {
      onFinish: () => form.reset("password", "password_confirmation"),
    });

  return (
    <>
      <Head title="Aceitar convite" />
      <AuthHeading title="Aceitar convite">
        {invitation.firstName}, você foi convidado(a) para usar o {productName}{" "}
        na conta{" "}
        <strong className="font-semibold text-ink">
          {invitation.accountName}
        </strong>
        .
        {invitation.needsPassword && (
          <>
            {" "}
            Crie a senha do seu login Liggo ({invitation.email}); ela vale em
            todos os produtos Liggo.
          </>
        )}
      </AuthHeading>

      <form
        noValidate
        className="grid gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          submit();
        }}
      >
        {invitation.needsPassword ? (
          <>
            <PasswordField
              label="Senha"
              name="password"
              autoComplete="new-password"
              autoFocus
              required
              strengthMeter={{
                personalWords: [invitation.email, invitation.firstName],
              }}
              value={form.data.password}
              onChange={(event) => form.setData("password", event.target.value)}
              error={form.errors.password}
            />
            <PasswordField
              label="Repita a senha"
              name="password_confirmation"
              autoComplete="new-password"
              required
              value={form.data.password_confirmation}
              onChange={(event) =>
                form.setData("password_confirmation", event.target.value)
              }
              error={form.errors.password_confirmation}
            />
          </>
        ) : (
          passwordError && (
            <p role="alert" className="text-[14px] text-red">
              {passwordError}
            </p>
          )
        )}
        <SubmitButton disabled={form.processing}>
          {invitation.needsPassword
            ? "Criar senha e aceitar"
            : "Aceitar convite"}
        </SubmitButton>
      </form>

      {back}
    </>
  );
}
