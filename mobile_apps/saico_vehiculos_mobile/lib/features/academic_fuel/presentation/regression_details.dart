import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import 'fuel_reference_cards.dart';

/// Shows the fitted line and the vehicle's fuel-load records. When [kilometers]
/// is provided it also draws the requested point.
class RegressionDetails extends StatelessWidget {
  const RegressionDetails({super.key, required this.calculation});

  final Map<String, dynamic> calculation;

  @override
  Widget build(BuildContext context) {
    final slope = (calculation['pendiente_mxn_km'] as num).toDouble();
    final intercept = (calculation['intercepto_mxn'] as num).toDouble();
    final hasResult = calculation['kilometros'] != null &&
        calculation['resultado_calculado_mxn'] != null;
    final kilometers =
        hasResult ? (calculation['kilometros'] as num).toDouble() : null;
    final range = List<num>.from(calculation['rango_km'] as List);
    final points = List<Map<String, dynamic>>.from(
        (calculation['puntos'] as List)
            .map((point) => Map<String, dynamic>.from(point as Map)));
    final realPoints = calculation['puntos_reales'] is List
        ? List<Map<String, dynamic>>.from((calculation['puntos_reales'] as List)
            .map((point) => Map<String, dynamic>.from(point as Map)))
        : <Map<String, dynamic>>[];
    final extrapolation = calculation['extrapolacion'] == true;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(spacing: 16, runSpacing: 4, children: [
          const _Legend(color: AppColors.primary, label: 'Registros de carga'),
          const _Legend(color: AppColors.accentRed, label: 'Tu recorrido'),
        ]),
        const SizedBox(height: 6),
        RegressionChart(
          points: points,
          realPoints: realPoints,
          slope: slope,
          intercept: intercept,
          kilometers: kilometers,
          minKm: range[0].toDouble(),
          maxKm: range[1].toDouble(),
        ),
        if (extrapolation) ...[
          const SizedBox(height: 6),
          const Text(
              'Distancia fuera del rango observado: el resultado es una extrapolación.',
              key: Key('regression-extrapolation'),
              style: TextStyle(color: AppColors.warning)),
        ],
        if (points.isEmpty) ...[
          const SizedBox(height: 6),
          Text(
              'Este vehículo no tiene registros de carga con odómetro para graficar.',
              style: Theme.of(context).textTheme.bodySmall),
        ],
        ExpansionTile(
          key: const Key('regression-details'),
          tilePadding: EdgeInsets.zero,
          title: const Text('Ver detalle del cálculo'),
          childrenPadding: const EdgeInsets.only(bottom: 12),
          children: [
            for (final point in points)
              Align(
                alignment: Alignment.centerLeft,
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 2),
                  child: Text(
                      '${point['fecha'] ?? ''} · ${_km(point['kilometros'] as num)} km · '
                      '\$${fuelNumber(point['costo_mxn'])} MXN'
                      '${point['precio_por_litro'] != null ? ' · \$${fuelNumber(point['precio_por_litro'], decimals: 2)}/L' : ''}',
                      key: ValueKey('regression-point-${point['fecha']}-${point['kilometros']}')),
                ),
              ),
            if (points.isEmpty)
              const Align(
                alignment: Alignment.centerLeft,
                child: Text('Sin registros de carga.'),
              ),
          ],
        ),
      ],
    );
  }
}

class RegressionChart extends StatelessWidget {
  const RegressionChart({
    super.key,
    required this.points,
    this.realPoints = const [],
    required this.slope,
    required this.intercept,
    required this.kilometers,
    required this.minKm,
    required this.maxKm,
  });

  final List<Map<String, dynamic>> points;
  final List<Map<String, dynamic>> realPoints;
  final double slope;
  final double intercept;
  final double? kilometers;
  final double minKm;
  final double maxKm;

  @override
  Widget build(BuildContext context) => Semantics(
        label:
            'Gráfica con ${points.length} registros de carga del vehículo y la recta ajustada',
        child: SizedBox(
          key: const Key('regression-chart'),
          height: 220,
          width: double.infinity,
          child: CustomPaint(
            painter: _RegressionPainter(
              points: points,
              realPoints: realPoints,
              slope: slope,
              intercept: intercept,
              kilometers: kilometers,
              minKm: minKm,
              maxKm: maxKm,
              textColor: Theme.of(context).colorScheme.onSurface,
              gridColor: Theme.of(context).dividerColor,
              surfaceColor: Theme.of(context).colorScheme.surface,
            ),
          ),
        ),
      );
}

class _RegressionPainter extends CustomPainter {
  _RegressionPainter({
    required this.points,
    required this.realPoints,
    required this.slope,
    required this.intercept,
    required this.kilometers,
    required this.minKm,
    required this.maxKm,
    required this.textColor,
    required this.gridColor,
    required this.surfaceColor,
  });

  final List<Map<String, dynamic>> points;
  final List<Map<String, dynamic>> realPoints;
  final double slope;
  final double intercept;
  final double? kilometers;
  final double minKm;
  final double maxKm;
  final Color textColor;
  final Color gridColor;
  final Color surfaceColor;

  double _x(Map<String, dynamic> point) =>
      (point['kilometros'] as num).toDouble();

  double _y(Map<String, dynamic> point) =>
      (point['costo_mxn'] as num).toDouble();

  @override
  void paint(Canvas canvas, Size size) {
    const left = 48.0;
    const top = 14.0;
    const right = 12.0;
    const bottom = 28.0;
    final width = math.max(1.0, size.width - left - right);
    final height = math.max(1.0, size.height - top - bottom);

    // Extend the visible domain with the real records and the requested point
    // so any distance can be drawn, even outside the training range.
    final xs = <double>[
      minKm,
      maxKm,
      for (final point in points) _x(point),
      for (final point in realPoints) _x(point),
      if (kilometers != null) kilometers!,
    ];
    final xMin = xs.reduce(math.min);
    final xMax = xs.reduce(math.max);
    final xSpan = math.max(1e-9, xMax - xMin);

    final ys = <double>[
      for (final point in points) _y(point),
      for (final point in realPoints) _y(point),
      slope * xMin + intercept,
      slope * xMax + intercept,
      if (kilometers != null) slope * kilometers! + intercept,
    ];
    var yMin = ys.reduce(math.min);
    var yMax = ys.reduce(math.max);
    final padding = math.max(1.0, (yMax - yMin) * 0.12);
    yMin = math.max(0, yMin - padding);
    yMax = yMax + padding;
    final ySpan = math.max(1e-9, yMax - yMin);

    double dx(double x) => left + (x - xMin) / xSpan * width;
    double dy(double y) => top + (1 - (y - yMin) / ySpan) * height;

    final grid = Paint()
      ..color = gridColor
      ..strokeWidth = 1;
    for (var i = 0; i <= 3; i++) {
      final y = top + height * i / 3;
      canvas.drawLine(Offset(left, y), Offset(left + width, y), grid);
    }

    final axis = Paint()
      ..color = textColor.withOpacity(0.55)
      ..strokeWidth = 1.2;
    canvas.drawLine(Offset(left, top), Offset(left, top + height), axis);
    canvas.drawLine(
        Offset(left, top + height), Offset(left + width, top + height), axis);

    final line = Paint()
      ..color = AppColors.primary
      ..strokeWidth = 2.5
      ..strokeCap = StrokeCap.round;
    canvas.drawLine(Offset(dx(xMin), dy(slope * xMin + intercept)),
        Offset(dx(xMax), dy(slope * xMax + intercept)), line);

    final pointFill = Paint()..color = AppColors.primary;
    final pointRing = Paint()
      ..color = surfaceColor
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.5;
    for (final point in points) {
      final center = Offset(dx(_x(point)), dy(_y(point)));
      canvas.drawCircle(center, 5, pointFill);
      canvas.drawCircle(center, 5, pointRing);
    }
    final realFill = Paint()..color = AppColors.warning;
    for (final point in realPoints) {
      final center = Offset(dx(_x(point)), dy(_y(point)));
      canvas.drawCircle(center, 4.5, realFill);
      canvas.drawCircle(center, 4.5, pointRing);
    }

    final km = kilometers;
    if (km != null) {
      final x = dx(km);
      final y = dy(slope * km + intercept);
      final dash = Paint()
        ..color = AppColors.accentRed
        ..strokeWidth = 1.4;
      for (var lineY = top; lineY < top + height; lineY += 8) {
        canvas.drawLine(Offset(x, lineY),
            Offset(x, math.min(lineY + 4, top + height)), dash);
      }
      for (var lineX = left; lineX < x; lineX += 8) {
        canvas.drawLine(
            Offset(lineX, y), Offset(math.min(lineX + 4, x), y), dash);
      }
      final selected = Offset(x, y);
      canvas.drawCircle(selected, 5.5, Paint()..color = AppColors.accentRed);
      canvas.drawCircle(selected, 5.5, pointRing);
      final label = TextPainter(
        text: TextSpan(
            text:
                '${_km(km)} km · \$${(slope * km + intercept).toStringAsFixed(2)}',
            style: const TextStyle(fontSize: 10, color: AppColors.accentRed)),
        textDirection: TextDirection.ltr,
      )..layout();
      final labelX =
          x + 6 + label.width <= left + width ? x + 6 : x - 6 - label.width;
      label.paint(canvas, Offset(math.max(left, labelX), math.max(0, y - 16)));
    }

    _label(canvas, '\$${yMax.round()}', Offset(4, top - 5), textColor,
        alignRight: true);
    _label(canvas, '\$${yMin.round()}', Offset(4, top + height - 7), textColor,
        alignRight: true);
    _label(
        canvas, '${_km(xMin)} km', Offset(left, top + height + 6), textColor);
    _label(canvas, '${_km(xMax)} km', Offset(left + width, top + height + 6),
        textColor,
        alignRight: true);
    _label(canvas, 'Costo (MXN)', Offset(left, 0), textColor);
  }

  void _label(Canvas canvas, String text, Offset position, Color color,
      {bool alignRight = false}) {
    final painter = TextPainter(
      text: TextSpan(text: text, style: TextStyle(fontSize: 10, color: color)),
      textDirection: TextDirection.ltr,
    )..layout(maxWidth: 120);
    painter.paint(
        canvas,
        Offset(alignRight ? position.dx - painter.width : position.dx,
            position.dy));
  }

  @override
  bool shouldRepaint(covariant _RegressionPainter old) =>
      old.points != points ||
      old.realPoints != realPoints ||
      old.slope != slope ||
      old.intercept != intercept ||
      old.kilometers != kilometers ||
      old.minKm != minKm ||
      old.maxKm != maxKm;
}

class _Legend extends StatelessWidget {
  const _Legend({required this.color, required this.label});
  final Color color;
  final String label;
  @override
  Widget build(BuildContext context) => Row(children: [
        Container(
            width: 10,
            height: 10,
            decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
        const SizedBox(width: 6),
        Flexible(
            child: Text(label, style: Theme.of(context).textTheme.bodySmall)),
      ]);
}

String signedNumber(double value, {int decimals = 6}) =>
    '${value < 0 ? '−' : ''}${value.abs().toStringAsFixed(decimals)}';

String regressionEquation(double slope, double intercept) =>
    'y = ${slope.toStringAsFixed(6)}·x '
    '${intercept < 0 ? '−' : '+'} ${intercept.abs().toStringAsFixed(6)}';

String regressionSubstitution(
        double slope, double intercept, double kilometers, double result) =>
    'y = ${slope.toStringAsFixed(6)} × ${_km(kilometers)} '
    '${intercept < 0 ? '−' : '+'} ${intercept.abs().toStringAsFixed(6)} '
    '= \$${result.toStringAsFixed(2)} MXN';

String _km(num value) => value == value.roundToDouble()
    ? '${value.round()}'
    : value.toStringAsFixed(1);
