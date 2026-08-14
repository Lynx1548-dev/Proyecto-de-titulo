import { ImagePlus } from "lucide-react";
import { useRef } from "react";

function VehicleImageUpload({ image, setImage }) {

    const inputRef = useRef(null);


    const handleImageChange = (e) => {

        const file = e.target.files[0];

        if (!file) return;

        const preview = URL.createObjectURL(file);

        setImage({
            file,
            preview,
        });
    };


    // Determinar qué imagen mostrar
    const imagePreview =
        typeof image === "string"
            ? image
            : image?.preview;


    return (
        <div className="flex flex-col gap-4">

            <div
                onClick={() => inputRef.current.click()}
                className="w-80 h-64 rounded-xl border-2 border-dashed border-gray-300 bg-white cursor-pointer hover:border-blue-500 transition flex items-center justify-center overflow-hidden"
            >

                {imagePreview ? (

                    <img
                        src={imagePreview}
                        alt="Vehículo"
                        className="w-full h-full object-cover"
                    />

                ) : (

                    <div className="flex flex-col items-center text-gray-400">

                        <ImagePlus size={55} />

                        <p className="mt-3 font-medium">
                            Seleccionar imagen
                        </p>

                    </div>

                )}

            </div>


            <input
                ref={inputRef}
                type="file"
                accept="image/*"
                onChange={handleImageChange}
                className="hidden"
            />

        </div>
    );
}

export default VehicleImageUpload;