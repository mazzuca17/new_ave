const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

function pantalla() {
    const elementos = new Map();
    const preparados = [];
    const document = {};
    const window = {};

    function $(selector) {
        if (typeof selector === 'function') {
            preparados.push(selector);
            return;
        }
        if (elementos.has(selector)) return elementos.get(selector);
        const clases = new Set(selector === '.wrapper' ? ['overlay-sidebar'] : []);
        const eventos = new Map();
        let contenido = '';
        let elemento;
        elemento = new Proxy({}, {
            get(_, propiedad) {
                if (propiedad === 'length') return 0;
                if (propiedad === 'ready') return callback => { preparados.push(callback); return elemento; };
                if (propiedad === 'on') return (nombre, callback) => { eventos.set(nombre, callback); return elemento; };
                if (propiedad === 'addClass') return clase => { clases.add(clase); return elemento; };
                if (propiedad === 'removeClass') return clase => { clases.delete(clase); return elemento; };
                if (propiedad === 'hasClass') return clase => clases.has(clase);
                if (propiedad === 'is') return () => false;
                if (propiedad === 'attr') return () => undefined;
                if (propiedad === 'html') return valor => {
                    if (valor === undefined) return contenido;
                    contenido = valor;
                    return elemento;
                };
                if (propiedad === 'pulsar') return () => {
                    assert.ok(eventos.has('click'), `Falta el manejador de ${selector}`);
                    eventos.get('click').call(elemento);
                };
                return () => elemento;
            }
        });
        elementos.set(selector, elemento);
        return elemento;
    }

    const archivo = path.join(__dirname, '../../public/js/atlantis.min.js');
    vm.runInNewContext(fs.readFileSync(archivo, 'utf8'), { $, document, window });
    preparados.forEach(callback => callback());
    return $;
}

test('el botón original de escritorio abre y cierra el sidebar con Atlantis', () => {
    const $ = pantalla();
    const boton = $('.sidenav-overlay-toggler');
    assert.equal($('.wrapper').hasClass('is-show'), false);
    boton.pulsar();
    assert.equal($('.wrapper').hasClass('is-show'), true);
    assert.equal(boton.hasClass('toggled'), true);
    assert.match(boton.html(), /icon-options-vertical/);
    boton.pulsar();
    assert.equal($('.wrapper').hasClass('is-show'), false);
    assert.equal(boton.hasClass('toggled'), false);
    assert.match(boton.html(), /icon-menu/);
});

test('el botón original móvil abre y cierra el sidebar sin bloquear la barra superior', () => {
    const $ = pantalla();
    const boton = $('.sidenav-toggler');
    boton.pulsar();
    assert.equal($('html').hasClass('nav_open'), true);
    $('.topbar-toggler').pulsar();
    assert.equal($('html').hasClass('topbar_open'), true);
    boton.pulsar();
    assert.equal($('html').hasClass('nav_open'), false);
    assert.equal($('html').hasClass('topbar_open'), true);
    $('.topbar-toggler').pulsar();
    assert.equal($('html').hasClass('topbar_open'), false);
});
