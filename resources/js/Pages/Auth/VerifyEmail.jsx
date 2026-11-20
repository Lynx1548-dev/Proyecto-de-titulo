import { useForm } from '@inertiajs/react';

export default function VerifyEmail({ status }) {
  const { post, processing } = useForm();

  function resend(event) {
    event.preventDefault();
    post(window.route('verification.send'));
  }

  return (
    <main className="min-h-screen bg-slate-100 p-6 flex items-center justify-center">
      <div className="w-full max-w-md rounded-xl bg-white p-8 shadow space-y-5">
        <h1 className="text-2xl font-bold">Verifica tu correo</h1>
        <p>Abre el enlace de verificación enviado a tu correo electrónico para continuar.</p>
        {status === 'verification-link-sent' && <p role="status" className="text-green-700">Te enviamos un nuevo enlace de verificación.</p>}
        <form onSubmit={resend}>
          <button type="submit" disabled={processing} className="rounded bg-blue-600 px-4 py-2 text-white disabled:opacity-60">Reenviar enlace</button>
        </form>
        <a href={window.route('filament.admin.pages.dashboard')} className="block text-blue-700 underline">Volver al panel</a>
      </div>
    </main>
  );
}
