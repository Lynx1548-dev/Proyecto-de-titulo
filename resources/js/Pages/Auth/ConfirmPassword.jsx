import { useForm } from '@inertiajs/react';

export default function ConfirmPassword() {
  const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

  function submit(event) {
    event.preventDefault();
    post(window.route('password.confirm'), { onFinish: () => reset('password') });
  }

  return (
    <main className="min-h-screen bg-slate-100 p-6 flex items-center justify-center">
      <form onSubmit={submit} className="w-full max-w-md rounded-xl bg-white p-8 shadow space-y-5">
        <h1 className="text-2xl font-bold">Confirma tu contraseña</h1>
        <p>Por seguridad, introduce tu contraseña antes de continuar.</p>
        <div>
          <label htmlFor="password" className="block font-medium">Contraseña</label>
          <input id="password" type="password" autoComplete="current-password" required value={data.password}
            onChange={(event) => setData('password', event.target.value)}
            className="mt-1 w-full rounded border p-2" aria-invalid={!!errors.password} aria-describedby={errors.password ? 'password-error' : undefined} />
          {errors.password && <p id="password-error" role="alert" className="text-red-700">{errors.password}</p>}
        </div>
        <button type="submit" disabled={processing} className="rounded bg-blue-600 px-4 py-2 text-white disabled:opacity-60">Confirmar</button>
        <a href={window.route('filament.admin.pages.dashboard')} className="block text-blue-700 underline">Volver al panel</a>
      </form>
    </main>
  );
}
