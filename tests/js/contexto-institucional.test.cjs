const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

function pantalla() {
    const eventos = {};
    const formularios = [];
    const envios = [];
    const datos = { school: '12', role: '34', token: 'token-original' };
    class Solicitud {
        open(metodo, url) { this.metodo = metodo; this.url = url; this.cabeceras = {}; }
        setRequestHeader(nombre, valor) { this.cabeceras[nombre.toLowerCase()] = valor; }
        send(cuerpo) { this.cuerpo = cuerpo; }
    }
    const document = {
        currentScript: { dataset: datos }, baseURI: 'https://ave.test/school/eventos/list',
        addEventListener(nombre, callback, captura) { eventos[nombre] = { callback, captura }; },
        querySelectorAll() { return formularios; },
        createElement() { return {}; }
    };
    const window = { location: { origin: 'https://ave.test' },
        fetch(recurso, opciones) { envios.push({ recurso, opciones }); return Promise.resolve(); }
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/contexto-institucional.js'), 'utf8'),
        { document, window, XMLHttpRequest: Solicitud, URL, Headers, Request, WeakMap, Set });
    return { eventos, formularios, envios, datos, window, Solicitud };
}

function formulario(metodo = 'post', action = '/school/eventos/store') {
    return { method: metodo, action, campos: {},
        querySelector(selector) { return this.campos[selector.match(/name="([^"]+)"/)[1]]; },
        appendChild(campo) { this.campos[campo.name] = campo; }
    };
}

test('AJAX conserva cuerpo y agrega el contexto original de la pantalla', () => {
    const { Solicitud, datos } = pantalla();
    datos.token = 'token-nuevo-en-otra-pantalla';
    const xhr = new Solicitud();
    xhr.open('POST', '/school/eventos/store');
    xhr.setRequestHeader('X-CSRF-TOKEN', 'csrf');
    xhr.send('title=Evento');
    assert.equal(xhr.cuerpo, 'title=Evento');
    assert.equal(xhr.cabeceras['x-context-token'], 'token-original');
    assert.equal(xhr.cabeceras['x-context-school'], '12');
    assert.equal(xhr.cabeceras['x-context-role'], '34');
    assert.equal(xhr.cabeceras['x-csrf-token'], 'csrf');
});

test('AJAX no reemplaza contexto explicito ni lo envia a terceros o lecturas', () => {
    const { Solicitud } = pantalla();
    const xhr = new Solicitud();
    xhr.open('PUT', '/school/eventos/update-event/1');
    xhr.setRequestHeader('X-Context-Token', 'token-del-formulario');
    xhr.send();
    assert.equal(xhr.cabeceras['x-context-token'], 'token-del-formulario');
    for (const [metodo, url] of [['POST', 'https://otro.test/'], ['GET', '/school/api/cursos']]) {
        xhr.open(metodo, url);
        xhr.send();
        assert.deepEqual(xhr.cabeceras, {});
    }
});

test('fetch soporta opciones, Request y Headers sin cambiar el contexto explicito', async () => {
    const { window, envios } = pantalla();
    await window.fetch('/school/eventos/delete-event/1', { method: 'DELETE', headers: { 'X-CSRF-TOKEN': 'csrf' } });
    assert.equal(envios[0].opciones.headers.get('X-Context-Token'), 'token-original');
    assert.equal(envios[0].opciones.headers.get('X-CSRF-TOKEN'), 'csrf');
    const solicitud = new Request('https://ave.test/escritura', { method: 'POST', headers: { 'X-Context-Token': 'explicito' }, body: 'dato' });
    await window.fetch(solicitud);
    assert.equal(envios[1].recurso, solicitud);
    assert.equal(envios[1].opciones.headers.get('X-Context-Token'), 'explicito');
    await window.fetch('https://otro.test/', { method: 'POST' });
    assert.equal(envios[2].opciones.headers, undefined);
    await window.fetch('/lectura');
    assert.equal(envios[3].opciones.headers, undefined);
});

test('formularios agregan contexto antes de FormData y preservan campos existentes', () => {
    const { eventos, formularios } = pantalla();
    const form = formulario();
    formularios.push(form);
    eventos.DOMContentLoaded.callback();
    assert.equal(form.campos.context_token.value, 'token-original');
    assert.equal(form.campos.context_school_id.value, '12');
    assert.equal(eventos.submit.captura, true);
    const dinamico = formulario();
    dinamico.campos.context_token = { value: 'token-del-formulario' };
    eventos.submit.callback({ target: dinamico });
    assert.equal(dinamico.campos.context_token.value, 'token-del-formulario');
    assert.equal(dinamico.campos.context_role_id.value, '34');
    const externo = formulario('post', 'https://otro.test/');
    eventos.submit.callback({ target: externo });
    assert.deepEqual(externo.campos, {});
});
