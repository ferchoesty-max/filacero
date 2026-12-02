<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

require_admin();

$fechaPedida = input_string($_GET, 'fecha', 10);
$fecha = today();

if ($fechaPedida !== '') {
    if (fecha_valida($fechaPedida)) {
        $fecha = $fechaPedida;
    } else {
        set_flash('La fecha indicada no es válida. Se muestran las métricas de hoy.', 'warning');
    }
}

$m = metricas_del_dia($fecha);

$pageTitle = 'Métricas del día';
require __DIR__ . '/../src/views/header.php';
?>

<main class="max-w-6xl mx-auto w-full px-4 py-8 flex-1">
    <div class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Métricas del día</h1>
            <p class="text-sm text-slate-500">
                Fecha consultada:
                <span class="font-medium text-indigo-600"><?= e($m['fecha']) ?></span>
            </p>
        </div>

        <form method="get" action="metricas.php" class="flex items-end gap-2">
            <div>
                <label for="fecha" class="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-1.5">
                    Elegir fecha
                </label>
                <input
                    type="date"
                    id="fecha"
                    name="fecha"
                    value="<?= e($m['fecha']) ?>"
                    class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-500 focus:outline-none"
                >
            </div>
            <button
                type="submit"
                class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2 rounded-xl transition cursor-pointer"
            >
                Ver
            </button>
            <?php if ($m['fecha'] !== today()): ?>
                <a href="metricas.php" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-medium text-slate-600 hover:bg-slate-100 transition">
                    Hoy
                </a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($m['emitidos'] === 0): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-10 text-center">
            <p class="text-slate-700 font-semibold">No hay turnos en esta fecha</p>
            <p class="text-sm text-slate-400 mt-1">Elige otro día o espera a que se emitan turnos.</p>
        </div>
    <?php else: ?>
        <?php
        $tarjetas = [
            ['Emitidos',   (string) $m['emitidos'],    'text-slate-900'],
            ['En espera',  (string) $m['en_espera'],   'text-amber-600'],
            ['Atendidos',  (string) $m['atendidos'],   'text-emerald-600'],
            ['Cancelados', (string) $m['cancelados'],  'text-rose-600'],
            ['Espera promedio',   duracion_legible($m['espera_promedio']),   'text-indigo-600'],
            ['Atención promedio', duracion_legible($m['atencion_promedio']), 'text-indigo-600'],
        ];
        ?>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6">
            <?php foreach ($tarjetas as [$etiqueta, $valor, $color]): ?>
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500"><?= e($etiqueta) ?></p>
                    <p class="mt-2 text-3xl font-extrabold tracking-tight <?= e($color) ?>"><?= e($valor) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($m['en_curso'] > 0): ?>
            <p class="text-sm text-slate-500 mb-6">
                Además, <?= e((string) $m['en_curso']) ?> turno(s) están llamados o en atención en este momento.
            </p>
        <?php endif; ?>

        <section class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
            <h2 class="text-lg font-semibold text-slate-800 mb-4">Cancelaciones y motivos</h2>

            <?php if ($m['motivos'] === []): ?>
                <div class="rounded-xl bg-slate-50 border border-slate-200 p-6 text-center">
                    <p class="text-sm text-slate-500">No hubo cancelaciones este día.</p>
                </div>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                                <th class="py-3 px-2">Folio</th>
                                <th class="py-3 px-2">Servicio</th>
                                <th class="py-3 px-2">Hora</th>
                                <th class="py-3 px-2">Motivo</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            <?php foreach ($m['motivos'] as $c): ?>
                                <?php $motivo = trim((string) ($c['motivo_cancelacion'] ?? '')); ?>
                                <tr class="hover:bg-slate-50 transition">
                                    <td class="py-3 px-2 font-bold text-slate-900"><?= e($c['folio']) ?></td>
                                    <td class="py-3 px-2 text-slate-700"><?= e($c['servicio_nombre']) ?></td>
                                    <td class="py-3 px-2 text-slate-500"><?= e(hora($c['cerrado_en'])) ?></td>
                                    <td class="py-3 px-2 <?= $motivo === '' ? 'text-slate-400 italic' : 'text-slate-700' ?>">
                                        <?= e($motivo === '' ? 'Sin motivo' : $motivo) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<?php require __DIR__ . '/../src/views/footer.php'; ?>  