<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Disponibilidad de Combustible - Consulta Pública</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/dompurify@3.1.7/dist/purify.min.js"></script>
    <style>
        .chat-md p {
            margin-bottom: 0.5rem;
        }
        .chat-md p:last-child {
            margin-bottom: 0;
        }
        .chat-md strong {
            color: #f8fafc;
            font-weight: 700;
        }
        .chat-md ul, .chat-md ol {
            padding-left: 1.25rem;
            margin: 0.4rem 0;
            list-style-type: disc;
        }
        .chat-md table {
            width: 100%;
            border-collapse: collapse;
            margin: 0.6rem 0;
            font-size: 0.78rem;
            background-color: rgba(2, 6, 23, 0.65);
        }
        .chat-md th, .chat-md td {
            border: 1px solid #334155;
            padding: 0.4rem 0.55rem;
            text-align: left;
            white-space: nowrap;
        }
        .chat-md th {
            background-color: rgba(15, 23, 42, 0.95);
            color: #7dd3fc;
            font-weight: 700;
        }
        .chat-md tr:nth-child(even) td {
            background-color: rgba(30, 41, 59, 0.35);
        }
    </style>
</head>

<body class="bg-slate-950 text-slate-100 min-h-screen p-4 md:p-8 overflow-x-hidden">
    <div id="main-contenido" class="max-w-7xl mx-auto transition-all duration-300">
        <header
            class="mb-8 text-center border-b border-slate-800 pb-4 flex flex-col items-center justify-center gap-4">
            <div>
                <h1 class="text-3xl font-extrabold text-sky-400">Estado de Estaciones de Servicio</h1>
                <p class="text-slate-400 text-sm mt-1">Consulta en tiempo real la disponibilidad de combustible para
                    conductores.</p>
            </div>
            <button type="button" onclick="alternarChat()"
                class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold transition-colors shadow-lg">
                💬 Consultar con Asistente
            </button>
        </header>

        <!-- Grilla de Estaciones -->
        <div id="estaciones-container" class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="text-slate-500 col-span-full text-center">Cargando estaciones de servicio...</div>
        </div>
    </div>
 

    <!-- Apartado de chat amplio y de alto completo a la derecha -->
    <div id="chat-conductor"
        class="hidden fixed top-5 bottom-20 right-5 z-50 w-[calc(100vw-2.5rem)] md:w-[34rem] bg-slate-900 text-slate-100 border border-slate-700 rounded-2xl shadow-2xl overflow-hidden flex flex-col">

        <!-- Cabecera del chat -->
        <div class="flex items-center justify-between px-4 py-3 bg-slate-950 border-b border-slate-800 shrink-0">
            <div>
                <h2 class="text-sm font-bold text-sky-400">Asistente de Estaciones</h2>
                <p class="text-[11px] text-slate-400">Consulta rápida sobre disponibilidad</p>
            </div>
            <button type="button" onclick="alternarChat()" aria-label="Cerrar chat"
                class="text-slate-400 hover:text-white text-lg leading-none px-1.5 py-1 rounded-lg hover:bg-slate-800 transition-colors">
                ✕
            </button>
        </div>

        <!-- Historial de mensajes -->
        <div id="chat-mensajes" class="flex-1 min-h-0 overflow-y-auto p-3.5 space-y-3 bg-slate-900/90 text-sm">
            <div class="bg-slate-800/80 border border-slate-700/60 rounded-xl px-3.5 py-2.5 text-slate-200">
                <span class="font-bold text-sky-400">Bot:</span> ¡Hola! Pregúntame qué estación tiene combustible o cuál
                está más baja.
            </div>
        </div>

        <!-- Formulario de consulta -->
        <form id="chat-form" class="p-3 bg-slate-950 border-t border-slate-800 flex gap-2 shrink-0">
            <input type="text" id="chat-input" placeholder="Escribe tu pregunta..." required autocomplete="off"
                class="flex-1 min-w-0 px-3 py-2 text-sm rounded-xl border border-slate-700 bg-slate-900 text-white placeholder-slate-500 focus:outline-none focus:border-sky-500" />
            <button type="submit"
                class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold transition-colors shrink-0">
                Enviar
            </button>
        </form>
    </div>

    <script>
        async function cargarEstaciones() {
            try {
                const response = await fetch('/api/estaciones/publicas');
                const estaciones = await response.json();

                const container = document.getElementById('estaciones-container');
                container.innerHTML = '';

                estaciones.forEach(estacion => {
                    const lectura = estacion.ultima_lectura;
                    const porcentaje = lectura ? lectura.porcentaje : 0;
                    const estado = lectura ? lectura.estado : 'Sin Datos';

                    let badgeColor = "bg-gray-800 text-gray-400 border-gray-700";
                    let estadoTexto = "Desconocido";
                    let icono = "❓";

                    if (estado === 'Normal') {
                        badgeColor = "bg-emerald-950 text-emerald-300 border-emerald-800";
                        estadoTexto = "Disponible";
                        icono = "🟢";
                    } else if (estado === 'Bajo') {
                        badgeColor = "bg-amber-950 text-amber-300 border-amber-800";
                        estadoTexto = "Nivel Bajo / Fila Alta";
                        icono = "🟡";
                    } else if (estado === 'Crítico') {
                        badgeColor = "bg-red-950 text-red-300 border-red-800";
                        estadoTexto = "Agotado / Sin Stock";
                        icono = "🔴";
                    }

                    const cardHtml = `
                        <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-lg hover:border-slate-700 transition-all">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <h2 class="text-xl font-bold text-white">${estacion.nombre}</h2>
                                    <p class="text-xs text-slate-400 mt-1">📍 ${estacion.ubicacion}</p>
                                </div>
                                <span class="px-3 py-1 text-xs font-bold rounded-full border ${badgeColor} flex items-center gap-1">
                                    ${icono} ${estadoTexto}
                                </span>
                            </div>

                            <div class="mt-6">
                                <div class="flex justify-between text-xs text-slate-400 mb-1 font-semibold">
                                    <span>Capacidad Tanque</span>
                                    <span>${porcentaje}% Disponible</span>
                                </div>
                                <div class="w-full bg-slate-950 rounded-full h-3 overflow-hidden border border-slate-800">
                                    <div class="h-full ${porcentaje <= 15 ? 'bg-red-500' : (porcentaje <= 35 ? 'bg-amber-500' : 'bg-blue-500')} transition-all duration-500" style="width: ${porcentaje}%"></div>
                                </div>
                            </div>

                            <div class="mt-6 pt-4 border-t border-slate-800 flex justify-between items-center text-xs text-slate-500">
                                <span>Actualizado: ${lectura ? new Date(lectura.created_at).toLocaleTimeString() : 'N/A'}</span>
                                <a href="/admin/estacion/${estacion.id}" class="text-sky-400 hover:underline font-semibold">Acceso Técnico →</a>
                            </div>
                        </div>
                    `;
                    container.innerHTML += cardHtml;
                });

            } catch (error) {
                console.error("Error al consultar estaciones públicas:", error);
            }
        }

        const mainContenido = document.getElementById('main-contenido');
        const chatBox = document.getElementById('chat-conductor');
        const form = document.getElementById('chat-form');
        const input = document.getElementById('chat-input');
        const mensajes = document.getElementById('chat-mensajes');

        function alternarChat() {
            const estaOculto = chatBox.classList.contains('hidden');
            chatBox.classList.toggle('hidden');
            mainContenido.classList.toggle('md:pr-[36rem]', estaOculto);

            if (estaOculto) {
                input.focus();
            }
        }

        function agregarMensaje(quien, texto) {
            const div = document.createElement('div');
            const esUsuario = quien === 'Tú';
            div.className = esUsuario
                ? 'bg-sky-950/70 border border-sky-800/60 rounded-xl px-3.5 py-2.5 text-slate-100 ml-8'
                : 'bg-slate-800/80 border border-slate-700/60 rounded-xl px-3.5 py-2.5 text-slate-200 mr-2';

            const strong = document.createElement('span');
            const etiquetaColor = esUsuario ? 'text-sky-300' : 'text-sky-400';
            strong.className = `font-bold ${etiquetaColor}`;
            strong.textContent = `${quien}: `;

            if (esUsuario) {
                const cuerpo = document.createElement('span');
                cuerpo.className = 'whitespace-pre-line';
                cuerpo.textContent = texto;
                div.appendChild(strong);
                div.appendChild(cuerpo);
            } else {
                const cuerpo = document.createElement('div');
                cuerpo.className = 'chat-md mt-1 overflow-x-auto';
                const htmlParseado = window.marked ? marked.parse(texto) : texto;
                cuerpo.innerHTML = window.DOMPurify ? DOMPurify.sanitize(htmlParseado) : htmlParseado;
                div.appendChild(strong);
                div.appendChild(cuerpo);
            }

            mensajes.appendChild(div);
            mensajes.scrollTop = mensajes.scrollHeight;
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const texto = input.value.trim();
            if (!texto) return;

            agregarMensaje('Tú', texto);
            input.value = '';
            input.disabled = true;

            const idCargando = 'msg-' + Date.now();
            const cargandoDiv = document.createElement('div');
            cargandoDiv.id = idCargando;
            cargandoDiv.className = 'text-xs text-slate-400 italic px-2 py-1';
            cargandoDiv.textContent = 'Bot: Consultando estaciones...';
            mensajes.appendChild(cargandoDiv);
            mensajes.scrollTop = mensajes.scrollHeight;

            try {
                const res = await fetch('/api/chat-publico', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ mensaje: texto })
                });

                const data = await res.json();
                document.getElementById(idCargando)?.remove();
                agregarMensaje('Bot', data.respuesta || 'Sin respuesta.');
            } catch (err) {
                document.getElementById(idCargando)?.remove();
                agregarMensaje('Bot', 'Error de conexión al consultar.');
            } finally {
                input.disabled = false;
                input.focus();
            }
        });

        setInterval(cargarEstaciones, 3000);
        cargarEstaciones();
    </script>
</body>

</html>