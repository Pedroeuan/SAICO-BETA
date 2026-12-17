import 'package:flutter/material.dart';
import '../../../core/widgets/app_select.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/layout/adaptive_page_scaffold.dart';
import '../../../core/network/network_error_formatter.dart';
import '../../../core/widgets/app_button.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/empty_state_widget.dart';
import '../../../core/widgets/vehicle_card.dart';
import '../../../core/widgets/load_error_view.dart';
import '../../auth/application/session_provider.dart';
import '../application/vehicle_operations_controller.dart';
import '../domain/vehicle_exit_models.dart';
import '../domain/request_validation.dart';
import '../../../core/widgets/validation_dialog.dart';

class RequestVehicleScreen extends ConsumerStatefulWidget {
  const RequestVehicleScreen({super.key});

  @override
  ConsumerState<RequestVehicleScreen> createState() =>
      _RequestVehicleScreenState();
}

class _RequestVehicleScreenState extends ConsumerState<RequestVehicleScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();
  final TextEditingController _reasonController = TextEditingController();

  DateTime _departureAt = DateTime.now().add(const Duration(minutes: 15));
  int? _vehicleId;
  int? _driverId;
  int? _requestedById;
  bool _isSubmitting = false;
  bool _attempted = false;
  bool _showingErrors = false;
  Map<String, String> _fieldErrors = {};

  Future<void> _showErrors(List<String> errors) async {
    if (_showingErrors) return;
    _showingErrors = true;
    try {
      await showValidationDialog(context,
          title: 'No se puede enviar la solicitud', errors: errors);
    } finally {
      _showingErrors = false;
    }
  }

  @override
  void dispose() {
    _reasonController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_isSubmitting || _showingErrors) return;
    final errors = validateVehicleRequest(
        vehicleId: _vehicleId,
        driverId: _driverId,
        requesterId: _requestedById,
        departureAt: _departureAt,
        reason: _reasonController.text);
    setState(() {
      _attempted = true;
      _fieldErrors = errors;
    });
    _formKey.currentState!.validate();
    if (errors.isNotEmpty) {
      await _showErrors(errors.values.toList());
      return;
    }

    setState(() => _isSubmitting = true);
    HapticFeedback.selectionClick();

    try {
      await ref.read(vehicleOperationsControllerProvider.notifier).createExit(
            vehicleId: _vehicleId!,
            driverId: _driverId!,
            requestedById: _requestedById!,
            departureAt: _departureAt,
            reason: _reasonController.text.trim(),
          );

      if (!mounted) {
        return;
      }

      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Salida registrada correctamente.')),
      );
      context.go('/home');
    } catch (error) {
      if (!mounted) {
        return;
      }

      setState(() {
        _fieldErrors = validationFieldErrors(error);
        _isSubmitting = false;
      });
      await _showErrors(validationErrors(error).isNotEmpty
          ? validationErrors(error)
          : [formatAppError(error)]);
    } finally {
      if (mounted) {
        setState(() => _isSubmitting = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(vehicleOperationsControllerProvider);
    final session = ref.watch(sessionProvider);

    return AdaptivePageScaffold(
      title: 'Nueva salida',
      child: state.when(
        data: (data) {
          if (data.activeExit != null) {
            return const EmptyStateWidget(
              title: 'Ya existe una salida activa',
              message:
                  'Primero finaliza la salida actual antes de registrar una nueva solicitud.',
            );
          }

          _requestedById ??=
              _findInitialRequesterId(data.users, session.currentUser?.id);

          final selectedVehicle = _findVehicle(data.vehicles, _vehicleId);
          final selectedDriver = _findUser(data.users, _driverId);
          final selectedRequester = _findUser(data.users, _requestedById);

          return Form(
            key: _formKey,
            autovalidateMode: _attempted
                ? AutovalidateMode.onUserInteraction
                : AutovalidateMode.disabled,
            child: LayoutBuilder(
              builder: (context, constraints) {
                final isWide = constraints.maxWidth >= 900;

                final leftColumn = <Widget>[
                  AppCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          'Vehículo y responsables',
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                        const SizedBox(height: 20),
                        AppSelect<int>(
                          isExpanded: true,
                          itemHeight: null,
                          value: _vehicleId,
                          decoration: InputDecoration(
                              labelText: 'Vehículo',
                              errorText: _fieldErrors['vehiculo_id']),
                          items: data.vehicles
                              .map(
                                (vehicle) => DropdownMenuItem<int>(
                                  value: vehicle.id,
                                  child: Text(vehicle.displayLabel),
                                ),
                              )
                              .toList(growable: false),
                          onChanged: (value) => setState(() {
                            _vehicleId = value;
                            _fieldErrors.remove('vehiculo_id');
                          }),
                          validator: (value) =>
                              value == null ? 'Selecciona un vehiculo.' : null,
                        ),
                        if (data.vehicles.isEmpty) ...<Widget>[
                          const SizedBox(height: 8),
                          const Text(
                            'No hay vehiculos disponibles con documentacion completa.',
                            style: TextStyle(color: Color(0xFFAF2A2A)),
                          ),
                        ],
                        const SizedBox(height: 16),
                        AppSelect<int>(
                          isExpanded: true,
                          itemHeight: null,
                          value: _driverId,
                          decoration: InputDecoration(
                              labelText: 'Chofer',
                              errorText: _fieldErrors['chofer_id']),
                          items: data.users
                              .map(
                                (user) => DropdownMenuItem<int>(
                                  value: user.id,
                                  child: Text('${user.name} - ${user.role}'),
                                ),
                              )
                              .toList(growable: false),
                          onChanged: (value) => setState(() {
                            _driverId = value;
                            _fieldErrors.remove('chofer_id');
                          }),
                          validator: (value) =>
                              value == null ? 'Selecciona un chofer.' : null,
                        ),
                        const SizedBox(height: 16),
                        AppSelect<int>(
                          isExpanded: true,
                          itemHeight: null,
                          value: _requestedById,
                          decoration: InputDecoration(
                              labelText: 'Solicitante',
                              errorText: _fieldErrors['solicitado_por']),
                          items: data.users
                              .map(
                                (user) => DropdownMenuItem<int>(
                                  value: user.id,
                                  child: Text('${user.name} - ${user.role}'),
                                ),
                              )
                              .toList(growable: false),
                          onChanged: (value) => setState(() {
                            _requestedById = value;
                            _fieldErrors.remove('solicitado_por');
                          }),
                          validator: (value) => value == null
                              ? 'Selecciona quien solicita el vehiculo.'
                              : null,
                        ),
                        const SizedBox(height: 16),
                        ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: const Text('Fecha de salida'),
                          subtitle: Text(
                            DateFormat('dd/MM/yyyy HH:mm').format(_departureAt),
                          ),
                          trailing: IconButton(
                            tooltip: 'Editar fecha de salida',
                            onPressed: _pickDepartureDateTime,
                            icon: const Icon(Icons.edit_calendar_outlined),
                          ),
                        ),
                        if (_fieldErrors['fecha_salida'] != null)
                          Text(_fieldErrors['fecha_salida']!,
                              style: TextStyle(
                                  color: Theme.of(context).colorScheme.error)),
                        const SizedBox(height: 16),
                        TextFormField(
                          controller: _reasonController,
                          minLines: 2,
                          maxLines: 4,
                          decoration: InputDecoration(
                              labelText: 'Motivo',
                              errorText: _fieldErrors['motivo']),
                          onChanged: (_) =>
                              setState(() => _fieldErrors.remove('motivo')),
                          validator: (value) {
                            final text = value?.trim() ?? '';
                            if (text.isEmpty) {
                              return 'Describe el motivo de la salida.';
                            }
                            if (text.length > 255) {
                              return 'El motivo no puede superar 255 caracteres.';
                            }
                            return null;
                          },
                        ),
                      ],
                    ),
                  ),
                ];

                final rightColumn = <Widget>[
                  if (selectedVehicle != null)
                    VehicleCard(
                      vehicle: selectedVehicle,
                      subtitle: 'Unidad seleccionada',
                    ),
                  if (selectedVehicle != null)
                    _InfoAlertCard(
                      title: 'Documentación',
                      message: selectedVehicle.isDocumentationComplete
                          ? 'Completa. Unidad disponible para asignar.'
                          : 'Documentacion ${selectedVehicle.documentationStatus}. No debe asignarse.',
                      isSuccess: selectedVehicle.isDocumentationComplete,
                    ),
                  if (selectedDriver != null)
                    _InfoAlertCard(
                      title: 'Licencia del chofer',
                      message: _driverMessage(selectedDriver, _departureAt),
                      isSuccess: selectedDriver.isLicenseValidAt(_departureAt),
                    ),
                  if (selectedRequester != null)
                    _InfoAlertCard(
                      title: 'Solicitante',
                      message: selectedRequester.canRequestVehicle
                          ? 'Este usuario puede solicitar vehiculos.'
                          : 'Este usuario no tiene permiso para solicitar vehiculos.',
                      isSuccess: selectedRequester.canRequestVehicle,
                    ),
                  AppCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: <Widget>[
                        AppButton(
                          icon: Icons.check_circle_outline,
                          label: _isSubmitting
                              ? 'Guardando salida...'
                              : 'Guardar salida',
                          isLoading: _isSubmitting,
                          onPressed: _submit,
                        ),
                      ],
                    ),
                  ),
                ];

                if (!isWide) {
                  return ListView(
                    children: <Widget>[
                      ...leftColumn,
                      const SizedBox(height: 16),
                      ...rightColumn.expand(
                          (item) => <Widget>[item, const SizedBox(height: 16)]),
                    ],
                  );
                }

                return SingleChildScrollView(
                    child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Expanded(
                      flex: 6,
                      child: Column(children: leftColumn),
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      flex: 4,
                      child: Column(
                        children: rightColumn
                            .expand((item) =>
                                <Widget>[item, const SizedBox(height: 16)])
                            .toList(growable: false),
                      ),
                    ),
                  ],
                ));
              },
            ),
          );
        },
        error: (error, _) => LoadErrorView(
            error: error,
            onRetry: () => ref
                .read(vehicleOperationsControllerProvider.notifier)
                .refreshData()),
        loading: () => const Center(child: CircularProgressIndicator()),
      ),
    );
  }

  Future<void> _pickDepartureDateTime() async {
    final now = DateTime.now();
    final date = await showDatePicker(
      context: context,
      firstDate: now,
      lastDate: now.add(const Duration(days: 30)),
      initialDate: _departureAt.isBefore(now) ? now : _departureAt,
    );

    if (date == null || !mounted) {
      return;
    }

    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(_departureAt),
    );

    if (time == null) {
      return;
    }

    setState(() {
      _departureAt = DateTime(
        date.year,
        date.month,
        date.day,
        time.hour,
        time.minute,
      );
      _fieldErrors.remove('fecha_salida');
    });
  }

  int? _findInitialRequesterId(List<CatalogUser> users, int? currentUserId) {
    for (final user in users) {
      if (user.id == currentUserId) {
        return user.id;
      }
    }

    return users.isEmpty ? null : users.first.id;
  }

  CatalogVehicle? _findVehicle(List<CatalogVehicle> vehicles, int? id) {
    if (id == null) {
      return null;
    }

    for (final vehicle in vehicles) {
      if (vehicle.id == id) {
        return vehicle;
      }
    }

    return null;
  }

  CatalogUser? _findUser(List<CatalogUser> users, int? id) {
    if (id == null) {
      return null;
    }

    for (final user in users) {
      if (user.id == id) {
        return user;
      }
    }

    return null;
  }

  String _driverMessage(CatalogUser user, DateTime departureAt) {
    if (!user.hasRegisteredLicense) {
      return 'El chofer no tiene licencia registrada.';
    }

    if (!user.isLicenseValidAt(departureAt)) {
      return 'La licencia del chofer esta vencida para la fecha seleccionada.';
    }

    return 'Licencia vigente para la fecha de salida.';
  }
}

class _InfoAlertCard extends StatelessWidget {
  const _InfoAlertCard({
    required this.title,
    required this.message,
    required this.isSuccess,
  });

  final String title;
  final String message;
  final bool isSuccess;

  @override
  Widget build(BuildContext context) {
    final background =
        isSuccess ? const Color(0xFFE8F4EE) : const Color(0xFFFCEAEA);
    final border =
        isSuccess ? const Color(0xFF2D7B52) : const Color(0xFFAF2A2A);

    return AppCard(
      padding: EdgeInsets.zero,
      child: Container(
        decoration: BoxDecoration(
          color: background,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: border),
        ),
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(title, style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 8),
            Text(message),
          ],
        ),
      ),
    );
  }
}
