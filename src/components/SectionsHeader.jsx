import { ArrowLeft } from "lucide-react";
import { useNavigate } from "react-router-dom";

function SectionsHeader({
  title,
  subtitle,
  backTo = "/dashboard",
  backText = "Volver al Dashboard",
}) {
  const navigate = useNavigate();

  return (
    <header className="mb-8">

      <button
        onClick={() => navigate(backTo)}
        className="flex items-center gap-2 text-blue-600 hover:text-blue-800 transition-colors"
      >
        <ArrowLeft size={20} />
        <span>{backText}</span>
      </button>

      <div className="mt-5 border-b border-gray-200 pb-6">
        <h1 className="text-3xl font-bold text-gray-900">
          {title}
        </h1>

        {subtitle && (
          <p className="text-gray-500 mt-2">
            {subtitle}
          </p>
        )}
      </div>

    </header>
  );
}

export default SectionsHeader;