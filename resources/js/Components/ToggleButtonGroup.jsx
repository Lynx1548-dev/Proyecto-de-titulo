function ToggleButtonGroup({
  label,
  options,
  value,
  onChange,
}) {
  return (
    <div>
      {label && (
        <label className="block font-medium mb-3">
          {label}
        </label>
      )}

      <div className="flex gap-4">
        {options.map((option) => (
          <button
            key={option}
            type="button"
            onClick={() => onChange(option)}
            className={`flex-1 py-3 rounded-lg border transition-colors
              ${
                value === option
                  ? "bg-blue-600 text-white border-blue-600"
                  : "bg-white text-gray-700 border-gray-300 hover:bg-gray-100"
              }`}
          >
            {option}
          </button>
        ))}
      </div>
    </div>
  );
}

export default ToggleButtonGroup;