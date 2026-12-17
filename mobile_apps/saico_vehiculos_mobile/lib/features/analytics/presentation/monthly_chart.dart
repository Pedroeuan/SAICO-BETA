import 'dart:math' as math;
import 'package:flutter/material.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/app_card.dart';

/// API counts only: grouped vertical columns, integer ticks, paged month windows.
class MonthlyChart extends StatefulWidget {
  const MonthlyChart({required this.months, super.key});
  final List<Map<String, dynamic>> months;
  @override
  State<MonthlyChart> createState() => _MonthlyChartState();
}

class _MonthlyChartState extends State<MonthlyChart> {
  int? _start;
  String? _selected;
  static const names = [
    'Ene',
    'Feb',
    'Mar',
    'Abr',
    'May',
    'Jun',
    'Jul',
    'Ago',
    'Sep',
    'Oct',
    'Nov',
    'Dic'
  ];
  String month(String key, {bool year = false}) {
    final parts = key.split('-');
    final index = parts.length > 1 ? int.tryParse(parts[1]) : null;
    if (index == null || index < 1 || index > 12) return key;
    return '${names[index - 1]}${year ? ' ${parts[0]}' : ''}';
  }

  @override
  Widget
      build(BuildContext context) =>
          AppCard(child: LayoutBuilder(builder: (context, constraints) {
            final data = [...widget.months]
              ..sort((a, b) => '${a['mes']}'.compareTo('${b['mes']}'));
            if (data.isEmpty) return const Text('No hay datos para graficar.');
            final largeText = MediaQuery.textScalerOf(context).scale(12) > 17;
            final count = constraints.maxWidth < 340 || largeText
                ? 3
                : constraints.maxWidth < 650
                    ? 6
                    : 9;
            final lastStart = math.max(0, data.length - count);
            final start = (_start ?? lastStart).clamp(0, lastStart);
            final visible =
                data.sublist(start, math.min(start + count, data.length));
            num? sum(String key) => visible.any((m) => m[key] is! num)
                ? null
                : visible.fold<num>(0, (n, m) => n + (m[key] as num));
            final total = sum('salidas'), completed = sum('finalizadas');
            final percent = total != null && total > 0 && completed != null
                ? 100 * completed / total
                : null;
            final peak = visible.fold<double>(
                1,
                (n, m) => math.max(
                    n,
                    math.max((m['salidas'] as num? ?? 0).toDouble(),
                        (m['finalizadas'] as num? ?? 0).toDouble())));
            final step = math.max(1, (peak / 4).ceil());
            final top = step * 4;
            final selected = visible.where((m) => m['mes'] == _selected);
            void select(Map<String, dynamic> m) =>
                setState(() => _selected = '${m['mes']}');
            return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Salidas por mes',
                      style: Theme.of(context).textTheme.titleMedium),
                  const SizedBox(height: 8),
                  Row(children: [
                    IconButton(
                        tooltip: 'Meses anteriores',
                        onPressed: start == 0
                            ? null
                            : () => setState(() {
                                  _start = math.max(0, start - count);
                                  _selected = null;
                                }),
                        icon: const Icon(Icons.chevron_left)),
                    Expanded(
                        child: Text(
                            '${month('${visible.first['mes']}', year: true)} – ${month('${visible.last['mes']}', year: true)}',
                            textAlign: TextAlign.center)),
                    IconButton(
                        tooltip: 'Meses siguientes',
                        onPressed: start >= lastStart
                            ? null
                            : () => setState(() {
                                  _start = math.min(lastStart, start + count);
                                  _selected = null;
                                }),
                        icon: const Icon(Icons.chevron_right)),
                  ]),
                  const Wrap(spacing: 16, runSpacing: 8, children: [
                    _Legend('Salidas', AppColors.primary),
                    _Legend('Finalizadas', AppColors.accentRed)
                  ]),
                  const SizedBox(height: 16),
                  SizedBox(
                      height: 190,
                      child: Row(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Column(
                                mainAxisAlignment:
                                    MainAxisAlignment.spaceBetween,
                                crossAxisAlignment: CrossAxisAlignment.end,
                                children: [
                                  for (var i = 4; i >= 0; i--)
                                    Text('${i * step}',
                                        key: ValueKey('axis-${i * step}'),
                                        style: Theme.of(context)
                                            .textTheme
                                            .labelSmall)
                                ]),
                            const SizedBox(width: 10),
                            Expanded(
                                child: LayoutBuilder(
                                    builder:
                                        (context, plot) => Stack(children: [
                                              const Column(
                                                  mainAxisAlignment:
                                                      MainAxisAlignment
                                                          .spaceBetween,
                                                  children: [
                                                    Divider(height: 1),
                                                    Divider(height: 1),
                                                    Divider(height: 1),
                                                    Divider(height: 1),
                                                    Divider(height: 1)
                                                  ]),
                                              Row(
                                                  crossAxisAlignment:
                                                      CrossAxisAlignment
                                                          .stretch,
                                                  children: [
                                                    for (final m in visible)
                                                      Expanded(
                                                          child: Semantics(
                                                              button: true,
                                                              selected:
                                                                  _selected ==
                                                                      m['mes'],
                                                              label:
                                                                  '${month('${m['mes']}', year: true)}, ${m['salidas'] ?? 'Sin datos'} salidas, ${m['finalizadas'] ?? 'Sin datos'} finalizadas',
                                                              child: InkWell(
                                                                  key: ValueKey(
                                                                      'month-${m['mes']}'),
                                                                  onTap: () =>
                                                                      select(m),
                                                                  child: Container(
                                                                      color: _selected == m['mes'] ? AppColors.primarySoft.withOpacity(.5) : null,
                                                                      padding: const EdgeInsets.symmetric(horizontal: 7),
                                                                      child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                                                                        _column(
                                                                            m['salidas'],
                                                                            top,
                                                                            plot.maxHeight,
                                                                            AppColors.primary),
                                                                        const SizedBox(
                                                                            width:
                                                                                3),
                                                                        _column(
                                                                            m['finalizadas'],
                                                                            top,
                                                                            plot.maxHeight,
                                                                            AppColors.accentRed),
                                                                      ]))))),
                                                  ]),
                                            ]))),
                          ])),
                  Padding(
                      padding: const EdgeInsets.only(left: 26, top: 8),
                      child: Row(children: [
                        for (final m in visible)
                          Expanded(
                              child: InkWell(
                                  onTap: () => select(m),
                                  child: Padding(
                                      padding: const EdgeInsets.symmetric(
                                          vertical: 8),
                                      child: Text(month('${m['mes']}'),
                                          textAlign: TextAlign.center,
                                          style: Theme.of(context)
                                              .textTheme
                                              .labelSmall)))),
                      ])),
                  const SizedBox(height: 8),
                  Text(selected.isEmpty
                      ? 'Selecciona un mes para ver sus valores.'
                      : '${month('${selected.first['mes']}', year: true)} · ${selected.first['salidas'] ?? 'Sin datos'} salidas · ${selected.first['finalizadas'] ?? 'Sin datos'} finalizadas'),
                  const Divider(height: 24),
                  Text('Periodo mostrado',
                      style: Theme.of(context).textTheme.labelMedium),
                  const SizedBox(height: 8),
                  Wrap(spacing: 16, runSpacing: 8, children: [
                    Text('Salidas: ${total ?? 'Sin datos'}'),
                    Text('Finalizadas: ${completed ?? 'Sin datos'}'),
                    Text(
                        'Cierre: ${percent == null ? 'Sin datos' : '${percent.toStringAsFixed(1)} %'}'),
                  ]),
                  const SizedBox(height: 8),
                  const Text(
                      'Conteos por fecha de salida. No se completan meses sin registros.',
                      style: TextStyle(color: AppColors.slate, fontSize: 12)),
                ]);
          }));

  Widget _column(dynamic value, int top, double height, Color color) =>
      Expanded(
          child: value is! num
              ? const Tooltip(
                  message: 'Sin datos',
                  child: Icon(Icons.remove, size: 12, color: AppColors.slate))
              : Container(
                  height: height * (value / top).clamp(0, 1),
                  decoration: BoxDecoration(
                      color: color,
                      borderRadius: const BorderRadius.vertical(
                          top: Radius.circular(4)))));
}

class _Legend extends StatelessWidget {
  const _Legend(this.text, this.color);
  final String text;
  final Color color;
  @override
  Widget build(BuildContext context) =>
      Row(mainAxisSize: MainAxisSize.min, children: [
        Container(
            width: 10,
            height: 10,
            decoration: BoxDecoration(
                color: color, borderRadius: BorderRadius.circular(3))),
        const SizedBox(width: 6),
        Flexible(child: Text(text)),
      ]);
}
