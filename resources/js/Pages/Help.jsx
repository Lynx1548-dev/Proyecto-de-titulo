import { Head, Link } from '@inertiajs/react';
import Navbar from '../Components/Navbar';

const schedule = [
  { days: 'Lunes a viernes', hours: '09:00 a 18:00', note: 'Retiros y devoluciones' },
  { days: 'Sábado', hours: '09:00 a 14:00', note: 'Retiros y devoluciones' },
  { days: 'Domingo', hours: '08:00 a 21:00', note: 'Solo devoluciones' },
  { days: 'Feriados', hours: 'No disponible', note: 'No hay retiros ni devoluciones' },
];

function Help() {
  const headingClass = 'mb-3 text-2xl font-bold text-slate-900';
  return (
    <>
      <Head title="Ayuda" />
      <Navbar />
      <main className="min-h-screen bg-slate-50 pb-16">
        <div className="mx-auto max-w-3xl px-4 pt-8 sm:px-6">
          <h1 className="mb-8 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Ayuda</h1>

          <section aria-labelledby="schedule-title" className="mb-10">
            <h2 id="schedule-title" className={headingClass}>Horarios en Limache</h2>
            <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
              <table className="w-full text-left">
                <caption className="sr-only">Horarios de retiro y devolución en Limache</caption>
                <thead className="bg-blue-50 text-sm text-slate-800">
                  <tr>
                    <th scope="col" className="px-4 py-3">Día</th>
                    <th scope="col" className="px-4 py-3">Horario</th>
                    <th scope="col" className="px-4 py-3">Atención</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                  {schedule.map((row) => (
                    <tr key={row.days}>
                      <th scope="row" className="px-4 py-3 font-semibold text-slate-900">{row.days}</th>
                      <td className="px-4 py-3 text-slate-800">{row.hours}</td>
                      <td className="px-4 py-3 text-slate-800">{row.note}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="mt-3 text-slate-700">Las horas se eligen en intervalos de 30 minutos y la devolución debe ser posterior al retiro.</p>
          </section>

          <section aria-labelledby="search-help-title" className="mb-10">
            <h2 id="search-help-title" className={headingClass}>Cómo buscar un vehículo</h2>
            <ol className="list-decimal space-y-2 pl-6 text-slate-800">
              <li>En <Link href="/" className="font-semibold text-blue-800 underline underline-offset-4">Rentacar</Link>, elige la fecha y la hora de retiro y de devolución.</li>
              <li>Pulsa «Buscar vehículos». Verás solo los vehículos libres en ese período.</li>
              <li>En Vehículos puedes filtrar por tipo, transmisión y precio diario, o usar «Cambiar fechas».</li>
              <li>Pulsa «Solicitar arriendo» en el vehículo que prefieras y completa tus datos.</li>
            </ol>
          </section>

          <section aria-labelledby="after-request-title">
            <h2 id="after-request-title" className={headingClass}>Después de enviar una solicitud</h2>
            <ul className="list-disc space-y-2 pl-6 text-slate-800">
              <li>Recibes un correo que confirma que recibimos tu solicitud. Todavía no es una reserva confirmada.</li>
              <li>Nuestro equipo la revisa y la aprueba o la rechaza.</li>
              <li>Si se aprueba, te avisamos por correo y el equipo se pone en contacto contigo para coordinar los siguientes pasos.</li>
              <li>Si no es posible aprobarla, te avisamos por correo con el motivo.</li>
            </ul>
          </section>
        </div>
      </main>
    </>
  );
}

export default Help;
