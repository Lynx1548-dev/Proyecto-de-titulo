const clients = [
    {
        id: 1,
        nombre: "Juan",
        apellido: "Pérez",
        rut: "12.345.678-9",
        telefono: "+56 9 1234 5678",
        correo: "juan.perez@gmail.com",
        observaciones: [
            {
                id: 1,
                titulo: "Entrega tardía del vehículo",
                descripcion:
                    "El cliente realizó la devolución del vehículo aproximadamente dos horas después del horario establecido en el contrato de arriendo. Se contactó al cliente para confirmar el retraso y se registró la situación para futuras reservas.",
                fecha: "05/08/2026",
            },
            {
                id: 2,
                titulo: "Daño menor en la puerta trasera derecha",
                descripcion:
                    "Durante la inspección realizada al momento de la devolución del vehículo se detectó un pequeño rasguño en la puerta trasera derecha. El daño no se encontraba registrado en la inspección previa a la entrega del vehículo.",
                fecha: "12/08/2026",
            },
            {
                id: 3,
                titulo: "Cliente solicita cambio de vehículo durante el período de arriendo",
                descripcion:
                    "El cliente informó que el vehículo inicialmente arrendado presentaba dificultades para transportar todo el equipaje de su grupo familiar. Se evaluó la disponibilidad de otros vehículos y finalmente se realizó un cambio por un modelo de mayor capacidad.",
                fecha: "18/08/2026",
            },
            {
                id: 4,
                titulo: "Observación relacionada con documentación",
                descripcion:
                    "Al momento de realizar el arriendo fue necesario solicitar nuevamente la documentación correspondiente debido a que el cliente no presentó inicialmente todos los antecedentes requeridos para completar correctamente el proceso de entrega del vehículo.",
                fecha: "24/08/2026",
            },
            {
                id: 5,
                titulo: "Combustible entregado en un nivel inferior al acordado",
                descripcion:
                    "El vehículo fue entregado al cliente con el estanque de combustible completo. Al momento de la devolución se constató que el nivel de combustible era considerablemente inferior al registrado en la entrega, por lo que se dejó constancia de la situación en la observación del arriendo.",
                fecha: "29/08/2026",
            },
            {
                id: 6,
                titulo: "Cliente frecuente",
                descripcion:
                    "El cliente ha realizado múltiples arriendos durante el último año y mantiene un historial de reservas recurrentes con la empresa. En sus últimos arriendos ha cumplido con los horarios de entrega y devolución establecidos.",
                fecha: "03/09/2026",
            },
            {
                id: 7,
                titulo: "Solicitud especial de entrega del vehículo en horario fuera de atención habitual",
                descripcion:
                    "El cliente solicitó realizar la entrega del vehículo fuera del horario habitual de atención debido a motivos relacionados con su viaje. La solicitud fue evaluada previamente y se coordinó la entrega con el personal disponible para dicha fecha.",
                fecha: "08/09/2026",
            },
            {
                id: 8,
                titulo: "El cliente informó una situación particular ocurrida durante el viaje y solicitó orientación respecto del procedimiento que debía seguir para informar correctamente el incidente a la empresa",
                descripcion:
                    "Durante el período de arriendo, el cliente se comunicó con la empresa para informar una situación ocurrida mientras utilizaba el vehículo. Se le explicó el procedimiento correspondiente, se solicitaron los antecedentes necesarios y posteriormente se registró la información entregada por el cliente para dejar constancia del caso y facilitar su revisión posterior.",
                fecha: "14/09/2026",
            },
            {
                id: 9,
                titulo: "Prueba de texto extremadamente largo para verificar comportamiento visual del sistema y desplazamiento dentro del panel lateral",
                descripcion:
                    "Esta observación corresponde exclusivamente a una prueba de interfaz. Se utiliza una descripción considerablemente extensa para verificar que el contenido pueda visualizarse correctamente cuando la cantidad de texto supera el espacio disponible inicialmente dentro del panel lateral. También permite comprobar que el texto mantenga una separación adecuada, que no provoque desbordamiento horizontal y que el usuario pueda desplazarse verticalmente cuando existan muchas observaciones registradas para un mismo cliente.",
                fecha: "20/09/2026",
            },
            {
                id: 10,
                titulo: "Observación de prueba",
                descripcion:
                    "Texto de prueba.",
                fecha: "22/09/2026",
            },
        ],
    },
    {
        id: 2,
        nombre: "María",
        apellido: "González",
        rut: "15.678.234-5",
        telefono: "+56 9 8765 4321",
        correo: "maria.gonzalez@gmail.com",
        observaciones: [
            {
                id: 1,
                titulo: "Cliente frecuente",
                descripcion:
                    "El cliente ha realizado múltiples arriendos durante el último año.",
                fecha: "10/08/2026",
            },
        ],
    },
    {
        id: 3,
        nombre: "Carlos",
        apellido: "Soto",
        rut: "18.456.789-2",
        telefono: "+56 9 4567 8910",
        correo: "carlos.soto@gmail.com",
        observaciones: [],
    },
];

export default clients;