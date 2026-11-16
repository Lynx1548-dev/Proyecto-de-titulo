import { Head, Link, useForm, usePage } from '@inertiajs/react';
import VehicleSummary from '../Components/VehicleSummary';
import RentalForm from '../Components/RentalForm';
import CustomerForm from '../Components/CustomerForm';
import { formatRutInput } from '../Components/formatRut';
import Navbar from '../Components/Navbar';

function RequestRental({ vehicle, period, submitUrl, days }) {
  const { flash } = usePage().props;
  const { data, setData, post, processing, errors } = useForm({ nombre: '', apellido: '', rut: '', correo: '', telefono: '', direccion: '' });
  const homeUrl = `/?${new URLSearchParams(period).toString()}`;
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
      <main className="min-h-screen bg-slate-100 p-6 md:p-10">
        <h1 className="text-4xl font-bold mb-8">Solicitar arriendo</h1>
        {flash?.notice && <div role="status" className="mb-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-blue-800">{flash.notice}</div>}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
          <form onSubmit={handleSubmit} className="lg:col-span-2 space-y-8">
            <RentalForm fechaInicio={period.start_date} fechaFin={period.end_date} horaInicio={period.start_time} horaFin={period.end_time} />
            <p className="text-gray-600">Para cambiar las fechas u horas, <Link href={homeUrl} className="text-blue-600 underline">vuelve al catálogo</Link>.</p>
            {(errors.start_date || errors.end_date || errors.start_time || errors.end_time) && <p role="alert" className="text-red-700">{errors.start_date || errors.end_date || errors.start_time || errors.end_time}</p>}
            <CustomerForm titulo="Datos del arrendatario" formData={data} handleChange={handleCustomerChange} errors={errors} required includeAddress />
            <button type="submit" disabled={processing} className="w-full bg-blue-600 text-white py-4 rounded-xl text-lg font-semibold hover:bg-blue-700 transition-colors disabled:opacity-60 disabled:cursor-wait">
              {processing ? 'Enviando…' : 'Enviar solicitud'}
            </button>
          </form>
          <div className="sticky top-8 self-start">
            <VehicleSummary {...vehicle} dias={days} total={days * vehicle.precio} />
          </div>
        </div>
      </main>
    </>
  );
}
export default RequestRental;
