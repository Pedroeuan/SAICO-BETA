import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../../core/widgets/app_select.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/network/network_error_formatter.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/validation_dialog.dart';
import '../data/fuel_models.dart';
import '../data/fuel_repository.dart';
import '../data/fuel_validation.dart';
import 'fuel_screen.dart';

class FuelFormScreen extends ConsumerStatefulWidget {
  const FuelFormScreen({required this.vehicle, super.key});
  final FuelVehicle vehicle;
  @override
  ConsumerState<FuelFormScreen> createState() => _FuelFormScreenState();
}

class _FuelFormScreenState extends ConsumerState<FuelFormScreen> {
  final _fields = <String, TextEditingController>{};
  final _submissionKey = newFuelSubmissionKey();
  Map<String, String> _errors = {};
  String _type = 'magna';
  bool _fullTank = false, _submitting = false, _dialogOpen = false;
  File? _ticket;

  @override
  void initState() {
    super.initState();
    for (final key in [
      'fecha_carga',
      'kilometraje',
      'litros',
      'costo_total',
      'proveedor',
      'observaciones'
    ]) {
      _fields[key] = TextEditingController();
    }
    _fields['fecha_carga']!.text =
        DateFormat('yyyy-MM-dd').format(DateTime.now());
    _fields['kilometraje']!.text = '${widget.vehicle.mileage}';
  }

  @override
  void dispose() {
    for (final field in _fields.values) {
      field.dispose();
    }
    super.dispose();
  }

  FuelDraft get _draft => FuelDraft(
      date: _fields['fecha_carga']!.text,
      mileage: _fields['kilometraje']!.text,
      liters: _fields['litros']!.text,
      cost: _fields['costo_total']!.text,
      type: _type,
      supplier: _fields['proveedor']!.text,
      fullTank: _fullTank,
      observations: _fields['observaciones']!.text,
      ticket: _ticket);

  Future<void> _showErrors(List<String> errors) async {
    _dialogOpen = true;
    try {
      await showValidationDialog(context,
          title: 'No se puede registrar la carga', errors: errors);
    } finally {
      _dialogOpen = false;
    }
  }

  Future<void> _submit() async {
    if (_submitting || _dialogOpen) return;
    final draft = _draft;
    final errors = validateFuel(draft);
    setState(() => _errors = errors);
    if (errors.isNotEmpty) {
      await _showErrors(errors.values.toList());
      return;
    }
    setState(() => _submitting = true);
    try {
      await ref
          .read(fuelRepositoryProvider)
          .create(widget.vehicle.id, draft, _submissionKey);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Carga de combustible registrada.')));
      context.pop(true);
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _submitting = false;
        _errors = validationFieldErrors(error);
      });
      final messages = validationErrors(error);
      await _showErrors([
        if (messages.isNotEmpty) ...messages else formatAppError(error),
        if (error is DioException &&
            (error.response == null ||
                (error.response?.statusCode ?? 0) >= 500))
          'El resultado del envío puede ser incierto. Conserva este formulario para reintentar con la misma identificación o revisa el historial antes de crear otra carga.',
      ]);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  Widget _field(String name, String label,
          {bool number = false, int lines = 1}) =>
      Padding(
          padding: const EdgeInsets.only(bottom: 16),
          child: TextFormField(
            key: ValueKey(name),
            controller: _fields[name],
            enabled: !_submitting,
            keyboardType: number
                ? const TextInputType.numberWithOptions(decimal: true)
                : TextInputType.text,
            minLines: lines,
            maxLines: lines,
            decoration:
                InputDecoration(labelText: label, errorText: _errors[name]),
            onChanged: (_) => setState(() => _errors.remove(name)),
          ));

  Future<void> _pickTicket(ImageSource source) async {
    try {
      final image = await ImagePicker().pickImage(source: source);
      if (image == null || !mounted) return;
      setState(() {
        _ticket = File(image.path);
        _errors.remove('ticket_url');
      });
    } catch (error) {
      if (mounted) {
        await _showErrors([
          'No se pudo seleccionar el comprobante. Comprueba los permisos de cámara o galería.'
        ]);
      }
    }
  }

  @override
  Widget build(BuildContext context) => AdaptivePageScaffold(
      title: 'Nueva carga',
      child: ListView(children: [
        AppCard(
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
              Text(widget.vehicle.label,
                  style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 16),
              _field('fecha_carga', 'Fecha de carga (AAAA-MM-DD)'),
              _field('kilometraje', 'Kilometraje', number: true),
              _field('litros', 'Litros', number: true),
              _field('costo_total', 'Costo total (MXN)', number: true),
              Text('Precio por litro: ${fuelMoney(_draft.price, decimals: 4)}'),
              const Text(
                  'El precio definitivo lo calcula Laravel a partir de litros y costo.'),
              if (_errors['precio_por_litro'] != null)
                Text(_errors['precio_por_litro']!,
                    style:
                        TextStyle(color: Theme.of(context).colorScheme.error)),
              const SizedBox(height: 16),
              AppSelect<String>(
                  value: _type,
                  isExpanded: true,
                  decoration: InputDecoration(
                      labelText: 'Tipo de combustible',
                      errorText: _errors['tipo_combustible']),
                  items: ['magna', 'premium', 'diesel', 'otro']
                      .map((t) => DropdownMenuItem(value: t, child: Text(t)))
                      .toList(),
                  onChanged: _submitting
                      ? null
                      : (type) => setState(() {
                            _type = type!;
                            _errors.remove('tipo_combustible');
                          })),
              const SizedBox(height: 16),
              _field('proveedor', 'Estación / proveedor (opcional)'),
              CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Tanque lleno'),
                  value: _fullTank,
                  onChanged: _submitting
                      ? null
                      : (value) => setState(() => _fullTank = value!)),
              _field('observaciones', 'Observaciones (opcional)', lines: 3),
              const Text(
                  'Comprobante opcional: fotografía JPG/PNG, hasta 10 MB. Los PDF existentes pueden abrirse con el enlace del historial.'),
              Wrap(spacing: 8, children: [
                TextButton.icon(
                    onPressed: _submitting
                        ? null
                        : () => _pickTicket(ImageSource.camera),
                    icon: const Icon(Icons.camera_alt_outlined),
                    label: const Text('Cámara')),
                TextButton.icon(
                    onPressed: _submitting
                        ? null
                        : () => _pickTicket(ImageSource.gallery),
                    icon: const Icon(Icons.photo_library_outlined),
                    label: const Text('Galería')),
                if (_ticket != null)
                  TextButton(
                      onPressed: _submitting
                          ? null
                          : () => setState(() => _ticket = null),
                      child: const Text('Quitar comprobante')),
              ]),
              if (_ticket != null)
                Text('Adjunto: ${_ticket!.path.split(RegExp(r'[/\\]')).last}'),
              if (_errors['ticket_url'] != null)
                Text(_errors['ticket_url']!,
                    style:
                        TextStyle(color: Theme.of(context).colorScheme.error)),
              const SizedBox(height: 16),
              AppButton(
                  label: _submitting ? 'Registrando carga...' : 'Guardar carga',
                  icon: Icons.save_outlined,
                  isLoading: _submitting,
                  onPressed: _submit),
            ])),
      ]));
}
