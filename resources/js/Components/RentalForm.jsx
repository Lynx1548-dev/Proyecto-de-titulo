function RentalForm({ fechaInicio, fechaFin, horaInicio, horaFin }) {
  const formatDate = (value) => new Intl.DateTimeFormat('es-CL', { dateStyle: 'long', timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`));
  return (
    <section className="bg-white rounded-2xl shadow-lg p-6">
      <h2 className="text-2xl font-bold mb-6">Datos del arriendo</h2>
      <dl className="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div><dt className="font-medium mb-2">Fecha de retiro</dt><dd className="rounded-lg bg-gray-50 border p-3"><time dateTime={fechaInicio}>{formatDate(fechaInicio)} · {horaInicio}</time></dd></div>
        <div><dt className="font-medium mb-2">Fecha de devolución</dt><dd className="rounded-lg bg-gray-50 border p-3"><time dateTime={fechaFin}>{formatDate(fechaFin)} · {horaFin}</time></dd></div>
      </dl>
    </section>
  );
}
export default RentalForm;
