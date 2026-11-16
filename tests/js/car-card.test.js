import React from 'react';
import { describe, expect, test } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import CarCard from '../../resources/js/Components/CarCard.jsx';

describe('CarCard', () => {
  test('offers the request as a link to the untouched signed URL', () => {
    const requestUrl = 'http://localhost/vehiculos/7/solicitar?start_date=2026-10-02&expires=1790000000&signature=abc123';
    const html = renderToStaticMarkup(React.createElement(CarCard, {
      id: 7, requestUrl, marca: 'Toyota', modelo: 'Yaris', tipo: 'Sedán', anio: 2024,
      combustible: 'Gasolina', transmision: 'Manual', pasajeros: 5, maletas: 2, precio: 30000, imagen: null,
    }));
    const link = new DOMParser().parseFromString(html, 'text/html').querySelector('a');

    expect(link.getAttribute('href')).toBe(requestUrl);
    expect(link.textContent.trim()).toBe('Solicitar arriendo');
  });
});
