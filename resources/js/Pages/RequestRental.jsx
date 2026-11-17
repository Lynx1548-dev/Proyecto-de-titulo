import { Head, Link, useForm } from '@inertiajs/react';
import VehicleSummary from '../Components/VehicleSummary';
import RentalForm from '../Components/RentalForm';
import CustomerForm from '../Components/CustomerForm';
import { formatRutInput } from '../Components/formatRut';
import Navbar from '../Components/Navbar';
import FlashMessages from '../Components/FlashMessages';

/** The last results page viewed, when it belongs to this same period, so its filters and page survive going back. */
function lastResultsUrlFor(period) {
  try {
    const stored = window.sessionStorage.getItem('lastResultsUrl');
    const query = new URLSearchParams(stored?.split('?')[1] ?? '');
    return stored && Object.entries(period).every(([key, value]) => query.get(key) === value) ? stored : null;
  } catch {
    return null;
  }
}

function RequestRental({ vehicle, period, submitUrl, days }) {
  const { data, setData, post, processing, errors } = useForm({ nombre: '', apellido: '', rut: '', correo: '', telefono: '', direccion: '' });
  const resultsUrl = lastResultsUrlFor(period) ?? `/vehiculos?${new URLSearchParams(period).toString()}`;
  const handleCustomerChange = (event) => {
    const input = event.currentTarget;
    const { name, value, selectionStart } = input;

    if (name !== 'rut') {
      setData(name, value);
      return;
    }

    const formattedRut = formatRutInput(value, selectionStart ?? value.length, data.rut, event.nativeEvent.inputType ?? '');
    setData(name, formattedRut.value);
    window.requestAnimationFrame(() => input.setSelectionRange(formattedRut.cursor, formattedRut.cursor));
  };
  const handleSubmit = (event) => {
    event.preventDefault();
    post(submitUrl, { preserveScroll: 'errors' });
  };
  return (
    <>
      <Head title={`Solicitar arriendo: ${vehicle.marca} ${vehicle.modelo}`} />
      <Navbar />
      <main className="min-h-screen bg-slate-50 pb-16">
        <div className="mx-auto max-w-6xl px-4 pt-8 sm:px-6">
          <Link href={resultsUrl} className="inline-flex min-h-11 items-center font-semibold text-blue-800 underline underline-offset-4">Volver a los resultados</Link>
          <h1 className="mt-2 mb-8 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Solicitar arriendo</h1>
          <FlashMessages />
          <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <form onSubmit={handleSubmit} className="lg:col-span-2 space-y-8">
              <RentalForm fechaInicio={period.start_date} fechaFin={period.end_date} horaInicio={period.start_time} horaFin={period.end_time} />
              <p className="text-slate-700">Para cambiar las fechas u horas, <Link href={resultsUrl} className="font-semibold text-blue-800 underline underline-offset-4">vuelve a los resultados</Link> y usa «Cambiar fechas».</p>
              {(errors.start_date || errors.end_date || errors.start_time || errors.end_time) && <p role="alert" className="font-medium text-red-700">{errors.start_date || errors.end_date || errors.start_time || errors.end_time}</p>}
              <CustomerForm titulo="Datos del arrendatario" formData={data} handleChange={handleCustomerChange} errors={errors} required includeAddress />
              <div className="rounded-2xl border border-blue-200 bg-blue-50 p-5">
                <p id="review-notice" className="mb-4 text-slate-800">
                  Al enviar, tu solicitud queda <strong>en revisión</strong>. No es una reserva confirmada: nuestro equipo la revisará y te avisará por correo si fue aprobada o rechazada.
                </p>
                <button type="submit" aria-describedby="review-notice" disabled={processing} className="min-h-12 w-full rounded-lg bg-blue-700 py-3 text-lg font-semibold text-white transition-colors hover:bg-blue-800 active:bg-blue-900 disabled:opacity-70">
                  {processing ? 'Enviando…' : 'Enviar solicitud para revisión'}
                </button>
              </div>
            </form>
            <div className="order-first lg:order-none lg:sticky lg:top-8 lg:self-start">
              <VehicleSummary {...vehicle} dias={days} total={days * vehicle.precio} />
            </div>
          </div>
        </div>
      </main>
    </>
  );
}
export default RequestRental;
