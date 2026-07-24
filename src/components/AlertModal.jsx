function AlertModal({
    open,
    title,
    description,
    buttonText = "Aceptar",
    onClose
}) {

    if (!open) return null;

    return (
        <div className="fixed inset-0 bg-black/40 flex items-center justify-center z-50">

            <div className="bg-white rounded-2xl shadow-xl p-8 w-full max-w-md">

                <h2 className="text-2xl font-bold mb-3">
                    {title}
                </h2>

                <p className="text-gray-600">
                    {description}
                </p>

                <button
                    onClick={onClose}
                    className="mt-8 w-full bg-blue-600 text-white py-3 rounded-lg hover:bg-blue-700 transition"
                >
                    {buttonText}
                </button>

            </div>

        </div>
    );
}

export default AlertModal;