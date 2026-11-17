function CustomerForm({ titulo, formData, handleChange, errors = {}, required = false, includeAddress = false }) {
  const fields = [
    { name: 'nombre', label: 'Nombre', type: 'text', placeholder: 'Ingrese su nombre', maxLength: 150 },
    { name: 'apellido', label: 'Apellido', type: 'text', placeholder: 'Ingrese su apellido', maxLength: 150 },
    { name: 'rut', label: 'RUT', type: 'text', placeholder: '12.345.678-5', maxLength: 20 },
    { name: 'correo', label: 'Correo electrónico', type: 'email', placeholder: 'correo@ejemplo.cl', maxLength: 255 },
    { name: 'telefono', label: 'Teléfono', type: 'tel', placeholder: '+56 9 1234 5678', maxLength: 30 },
    ...(includeAddress ? [{ name: 'direccion', label: 'Dirección (opcional)', type: 'text', placeholder: 'Calle, número y comuna', maxLength: 255, required: false }] : []),
  ];
  return (
    <div className="rounded-2xl border border-slate-200 bg-white p-6">
      <h2 className="text-2xl font-bold mb-6">{titulo}</h2>
      <div className="space-y-5">
        {fields.map((field) => (
          <div key={field.name}>
            <label htmlFor={`contact-${field.name}`} className="block font-medium mb-2">{field.label}</label>
            <input id={`contact-${field.name}`} type={field.type} name={field.name} value={formData[field.name] ?? ''} onChange={handleChange} placeholder={field.placeholder} maxLength={field.maxLength} required={field.required ?? required} aria-invalid={!!errors[field.name]} aria-describedby={errors[field.name] ? `error-${field.name}` : undefined} className="w-full min-h-11 rounded-lg border border-slate-500 px-3 py-2 aria-[invalid=true]:border-red-700" />
            {errors[field.name] && <p id={`error-${field.name}`} role="alert" className="mt-1.5 text-sm font-medium text-red-700">{errors[field.name]}</p>}
          </div>
        ))}
      </div>
    </div>
  );
}
export default CustomerForm;
