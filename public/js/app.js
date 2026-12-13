const API = '/seguimiento-paquetes/public/index.php/api'; 

let estadoActual = 'pendiente';
let paqueteSeleccionado = null;

// --- LÓGICA DE SUCURSALES ---
let sucursalActual = localStorage.getItem('sucursal_actual') || null;

function seleccionarSucursal(id, nombre) {
  sucursalActual = id;
  localStorage.setItem('sucursal_actual', id);
  
  // Ocultar modal
  document.getElementById('modalSucursal').style.display = 'none';
  
  // Cambiar título del header (el que tiene el icono)
  document.getElementById('tituloSucursal').innerHTML = `📦 Seguimiento de Paquetería - <span style="color:#4ade80;">${nombre}</span>`;
  
  // NUEVO: Cambiar el título de la pestaña del navegador
  document.getElementById('tituloPagina').textContent = `${nombre}`;
  
  // Mostrar botón de cambiar
  document.getElementById('btnCambiarSucursal').style.display = 'inline-block';
  
  cargarTabla();
}

document.getElementById('btnCambiarSucursal').addEventListener('click', () => {
  document.getElementById('modalSucursal').style.display = 'flex';
});

if (!sucursalActual) {
  document.getElementById('modalSucursal').style.display = 'flex';
} else {
  const nombreSuc = (sucursalActual == '1') ? 'Marquelia' : 'Copala';
  
  // Cambiar título del header
  document.getElementById('tituloSucursal').innerHTML = `📦 Seguimiento de Paquetería - <span style="color:#4ade80;">${nombreSuc}</span>`;
  
  // NUEVO: Cambiar título de la pestaña al recargar
  document.getElementById('tituloPagina').textContent = `${nombreSuc}`;
  
  document.getElementById('btnCambiarSucursal').style.display = 'inline-block';
}

// --- EL RESTO DEL SISTEMA ---
async function apiFetch(url, opts = {}) {
  const res = await fetch(url, opts);
  const data = await res.json();
  if (!data.ok) throw new Error(data.error || 'Error');
  return data.data;
}

function fmtFecha(f) {
  if (!f) return '';
  const [y, m, d] = f.split(' ')[0].split('-');
  return `${d}/${m}/${y}`;
}

async function cargarTabla() {
  if (!sucursalActual) return;
  
  const tbody = document.querySelector('#tabla tbody');
  tbody.innerHTML = '<tr><td colspan="7">Cargando...</td></tr>';
  
  try {
    const rows = await apiFetch(`${API}/paquetes?estado=${estadoActual}&sucursal=${sucursalActual}`);
    
    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="7">Sin registros</td></tr>';
    } else if (estadoActual === 'entregado') {
      const hoyStr = new Date().toLocaleDateString('fr-CA');
      const entregadosHoy = rows.filter(r => r.fecha_entrega && r.fecha_entrega.startsWith(hoyStr));
      const entregadosAnteriores = rows.filter(r => r.fecha_entrega && !r.fecha_entrega.startsWith(hoyStr));

      let html = '';
      if (entregadosHoy.length > 0) {
        html += `<tr><td colspan="7" style="background:#ecfdf5; font-weight:bold; color:#047857;">--- Entregados el día de HOY ---</td></tr>`;
        html += entregadosHoy.map(r => filaHTML(r)).join('');
      }
      if (entregadosAnteriores.length > 0) {
        html += `<tr><td colspan="7" style="background:#ccfbf1; font-weight:bold; color:#0f766e; border-top:2px solid #ccc;">--- Entregados en DÍAS ANTERIORES ---</td></tr>`;
        html += entregadosAnteriores.map(r => filaHTML(r)).join('');
      }
      tbody.innerHTML = html;
    } else {
      tbody.innerHTML = rows.map(r => filaHTML(r)).join('');
    }
    
    tbody.querySelectorAll('[data-entregar]').forEach(btn => {
      btn.addEventListener('click', () => abrirModal(Number(btn.dataset.entregar), rows));
    });
    tbody.querySelectorAll('[data-guardar]').forEach(btn => {
      btn.addEventListener('click', () => guardarPaquete(Number(btn.dataset.guardar)));
    });

  } catch (e) {
    tbody.innerHTML = `<tr><td colspan="7">Error: ${e.message}</td></tr>`;
  }
  await actualizarContadores();
}

function filaHTML(r) {
  const antig = (r.estado === 'rezago' || r.estado === 'guardado')
    ? `<span style="color:#b45309;font-weight:600">${r.dias_antiguedad} días</span>` : '';
  const estadoTxt = r.estado === 'entregado'
    ? `Entregado ${fmtFecha(r.fecha_entrega)}<br><small>${r.guia_entrega || 'sin guía'}</small>` : '';
  let botones = '';
  if (r.estado === 'pendiente') {
    botones = `
      <button class="btn btn-ok" data-entregar="${r.id}">Entregar</button>
      <button class="btn" style="background:#d97706; margin-left:5px;" data-guardar="${r.id}">Resguardar</button>
    `;
  } else if (r.estado === 'rezago' || r.estado === 'guardado') {
    botones = `<button class="btn btn-ok" data-entregar="${r.id}">Entregar</button>`;
  }
  const nombreTd = `${r.nombre} ${r.guia_entrega ? `<br><small style="color:#666;">Guía: ${r.guia_entrega}</small>` : ''}`;

  return `<tr class="${r.estado}">
    <td>${r.folio}</td>
    <td>${nombreTd}</td>
    <td>${r.telefono || ''}</td>
    <td>${fmtFecha(r.fecha_registro)}</td>
    <td>${antig}</td>
    <td>${estadoTxt}</td>
    <td style="white-space:nowrap;">${botones}</td>
  </tr>`;
}

async function guardarPaquete(id) {
  if (!confirm('¿Mandar este paquete a la bandeja de Resguardo?')) return;
  const formData = new FormData();
  formData.append('id', id);
  formData.append('guia', '');
  formData.append('tipo_entrega', 'simbólica');

  try {
    await fetch(`${API}/entregar`, { method: 'POST', body: formData });
    cargarTabla();
  } catch (e) {
    alert('Error: ' + e.message);
  }
}

document.querySelectorAll('.tab').forEach(tab => {
  tab.addEventListener('click', () => {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    tab.classList.add('active');
    estadoActual = tab.dataset.estado;
    cargarTabla();
  });
});

const inputBuscar = document.getElementById('inputBuscar');
const contResultados = document.getElementById('resultadosBusqueda');
let timerBuscar = null;

inputBuscar.addEventListener('input', () => {
  clearTimeout(timerBuscar);
  const q = inputBuscar.value.trim();
  if (!sucursalActual || q.length < 2) {
    contResultados.innerHTML = '';
    contResultados.style.display = 'none';
    return;
  }

  timerBuscar = setTimeout(async () => {
    contResultados.style.display = 'block'; 
    contResultados.innerHTML = '<p style="padding:10px;">Buscando...</p>';
    try {
      const rows = await apiFetch(`${API}/buscar?nombre=${encodeURIComponent(q)}&sucursal=${sucursalActual}`);
      if (!rows.length) {
        contResultados.innerHTML = '<p style="padding:10px;">Sin coincidencias</p>';
        return;
      }
      contResultados.innerHTML = '<h3 style="padding:10px; margin:0; border-bottom:1px solid #ccc;">Resultados</h3>' + rows.map(r => {
        let estadoVisual = r.estado;
        if (r.estado === 'rezago') estadoVisual = 'En Almacén';
        if (r.estado === 'guardado') estadoVisual = 'En Resguardo';
        if (r.estado === 'pendiente') estadoVisual = 'En Ruta';
        return `
        <div style="padding:12px; border-bottom:1px solid #eee; display:flex; justify-content:space-between; align-items:center; background:#fff;">
          <div>
            <strong>${r.nombre}</strong> <small>(${estadoVisual})</small><br>
            <small style="color:#666;">Folio ${r.folio} · ${fmtFecha(r.fecha_registro)} ${r.guia_entrega ? '· Guía: '+r.guia_entrega : ''}</small>
          </div>
          <div>
            ${r.estado === 'pendiente' 
              ? `<button class="btn btn-ok" data-entregar="${r.id}">Entregar</button>
                 <button class="btn" style="background:#d97706; margin-left:5px;" data-guardar="${r.id}">Resguardar</button>` 
              : (r.estado === 'rezago' || r.estado === 'guardado'
                  ? `<button class="btn btn-ok" data-entregar="${r.id}">Entregar</button>`
                  : `<span style="color:#059669; font-size:0.85rem; font-weight:bold;">✅ Entregado</span>`)
            }
          </div>
        </div>
      `}).join('');
      contResultados.querySelectorAll('[data-entregar]').forEach(btn => {
        btn.addEventListener('click', () => {
          abrirModal(Number(btn.dataset.entregar), rows);
          contResultados.style.display = 'none';
          inputBuscar.value = '';
        });
      });
      contResultados.querySelectorAll('[data-guardar]').forEach(btn => {
        btn.addEventListener('click', () => {
          guardarPaquete(Number(btn.dataset.guardar));
          contResultados.style.display = 'none';
          inputBuscar.value = '';
        });
      });
    } catch (e) {
      contResultados.innerHTML = `<p style="padding:10px; color:red;">Error: ${e.message}</p>`;
    }
  }, 300);
});

function abrirModal(id, rows) {
  const p = rows.find(r => r.id === id);
  if (!p) return;
  paqueteSeleccionado = p;
  document.getElementById('mFolio').textContent = p.folio;
  document.getElementById('mNombre').textContent = p.nombre;
  document.getElementById('mFecha').textContent = fmtFecha(p.fecha_registro);
  document.getElementById('mGuia').value = p.guia_entrega || '';
  document.getElementById('modalEntrega').classList.remove('hidden');
  setTimeout(() => document.getElementById('mGuia').focus(), 100);
}

document.getElementById('btnCancelar').addEventListener('click', () => {
  document.getElementById('modalEntrega').classList.add('hidden');
  paqueteSeleccionado = null;
});

document.getElementById('btnConfirmar').addEventListener('click', async () => {
  if (!paqueteSeleccionado) return;
  const guia = document.getElementById('mGuia').value.trim();
  const tipo = document.querySelector('input[name="tipoEntrega"]:checked').value;
  if (!guia && !confirm('No escaneaste guía. ¿Continuar sin guía?')) return;

  const formData = new FormData();
  formData.append('id', paqueteSeleccionado.id);
  formData.append('guia', guia);
  formData.append('tipo_entrega', tipo);

  try {
    const res = await fetch(`${API}/entregar`, { method: 'POST', body: formData });
    const data = await res.json();
    if (!data.ok) throw new Error(data.error);

    document.getElementById('modalEntrega').classList.add('hidden');
    paqueteSeleccionado = null;
    inputBuscar.value = '';
    contResultados.innerHTML = '';
    cargarTabla();
  } catch (e) {
    alert('Error: ' + e.message);
  }
});

document.getElementById('mGuia').addEventListener('keydown', e => {
  if (e.key === 'Enter') document.getElementById('btnConfirmar').click();
});

document.getElementById('btnImportar').addEventListener('click', () => {
  document.getElementById('fileExcel').click();
});
document.getElementById('fileExcel').addEventListener('change', async (e) => {
  const file = e.target.files[0];
  if (!file || !sucursalActual) return;
  const form = new FormData();
  form.append('archivo', file);
  form.append('sucursal', sucursalActual);
  
  try {
    const res = await fetch(`${API}/import`, { method: 'POST', body: form });
    const data = await res.json();
    if (!data.ok) throw new Error(data.error);
    const r = data.data;
    let msg = `✅ Importados: ${r.importados}`;
    if (r.rechazados.length) msg += `\n⚠️ Rechazados:\n` + r.rechazados.join('\n');
    alert(msg);
    cargarTabla();
  } catch (e) {
    alert('Error: ' + e.message);
  } finally {
    e.target.value = '';
  }
});

document.getElementById('btnCerrarDia').addEventListener('click', async () => {
  if (!sucursalActual) return;
  if (!confirm('¿Cerrar el día? Los pendientes pasarán a Almacén.')) return;
  
  const formData = new FormData();
  formData.append('sucursal', sucursalActual);

  try {
    const res = await fetch(`${API}/cerrar-dia`, { method: 'POST', body: formData });
    const data = await res.json();
    if (!data.ok) throw new Error(data.error);
    alert(`Día cerrado. Paquetes movidos a Almacén: ${data.data.movidos}`);
    cargarTabla();
  } catch (e) {
    alert('Error: ' + e.message);
  }
});

async function actualizarContadores() {
  if (!sucursalActual) return;
  try {
    const pendientes = await apiFetch(`${API}/paquetes?estado=pendiente&sucursal=${sucursalActual}`);
    const entregados = await apiFetch(`${API}/paquetes?estado=entregado&sucursal=${sucursalActual}`);
    const rezagos    = await apiFetch(`${API}/paquetes?estado=rezago&sucursal=${sucursalActual}`);
    const guardados  = await apiFetch(`${API}/paquetes?estado=guardado&sucursal=${sucursalActual}`);

    const hoyStr = new Date().toLocaleDateString('fr-CA');
    const contEntregadosHoy = entregados.filter(p => 
      p.fecha_entrega && p.fecha_entrega.startsWith(hoyStr) && 
      p.fecha_registro === hoyStr
    ).length;

    document.getElementById('contadorRuta').textContent = pendientes.length;
    document.getElementById('contadorEntregados').textContent = contEntregadosHoy;
    document.getElementById('contadorResguardo').textContent = guardados.length;
    document.getElementById('contadorAlmacen').textContent = rezagos.length;
  } catch (e) {
    console.error('Error al actualizar contadores:', e);
  }
}

if (sucursalActual) {
  cargarTabla();
}