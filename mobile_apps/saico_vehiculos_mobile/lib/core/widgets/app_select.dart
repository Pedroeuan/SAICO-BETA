import 'package:flutter/material.dart';
import '../theme/app_colors.dart';

/// Presentation-only selector. Original option values and validators are retained.
class AppSelect<T> extends StatelessWidget {
  const AppSelect(
      {super.key,
      required this.items,
      required this.onChanged,
      this.value,
      this.decoration = const InputDecoration(),
      this.validator,
      this.hint,
      this.isExpanded = true,
      this.itemHeight});
  final List<DropdownMenuItem<T>> items;
  final ValueChanged<T?>? onChanged;
  final T? value;
  final InputDecoration decoration;
  final FormFieldValidator<T>? validator;
  final Widget? hint;
  final bool isExpanded;
  final double? itemHeight;

  String _label(DropdownMenuItem<T> item) => item.child is Text
      ? (item.child as Text).data ?? ''
      : '${item.value ?? ''}';
  bool get _searchable =>
      items.length >= 6 ||
      RegExp('veh[ií]culo|chofer|solicit', caseSensitive: false)
          .hasMatch(decoration.labelText ?? '');

  Future<void> _open(BuildContext context, FormFieldState<T> field) async {
    FocusScope.of(context).unfocus();
    final selection = await showModalBottomSheet<DropdownMenuItem<T>>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        showDragHandle: true,
        shape: const RoundedRectangleBorder(
            borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
        builder: (_) => _OptionsSheet<T>(
            items: items,
            label: decoration.labelText ?? 'Selecciona',
            selected: field.value,
            labelOf: _label,
            searchable: _searchable));
    if (selection != null && context.mounted) {
      field.didChange(selection.value);
      onChanged?.call(selection.value);
    }
  }

  @override
  Widget build(BuildContext context) => _SelectFormField<T>(
      value: value,
      validator: validator,
      builder: (field) {
        final matching = items.where((item) => item.value == field.value);
        final text = matching.isEmpty ? null : _label(matching.first);
        final enabled = onChanged != null;
        final border = OutlineInputBorder(
            borderRadius: BorderRadius.circular(16),
            borderSide: const BorderSide(color: AppColors.line));
        final label = decoration.labelText;
        return Semantics(
            button: true,
            enabled: enabled,
            label: label,
            value: text,
            child: Material(
                color: Colors.transparent,
                child: InkWell(
                  onTap: enabled ? () => _open(context, field) : null,
                  borderRadius: BorderRadius.circular(16),
                  child: InputDecorator(
                      isEmpty: false,
                      decoration: decoration.copyWith(
                        labelText: validator != null && label != null
                            ? '$label *'
                            : label,
                        floatingLabelBehavior: FloatingLabelBehavior.always,
                        enabled: enabled,
                        errorText: decoration.errorText ?? field.errorText,
                        errorMaxLines: 5,
                        filled: true,
                        fillColor: enabled ? Colors.white : AppColors.canvas,
                        contentPadding: const EdgeInsets.symmetric(
                            horizontal: 16, vertical: 16),
                        border: border,
                        enabledBorder: border,
                        errorBorder: border.copyWith(
                            borderSide: const BorderSide(
                                color: AppColors.danger, width: 1.3)),
                        prefixIcon: decoration.prefixIcon,
                      ),
                      child: Row(children: [
                        Expanded(
                            child: Tooltip(
                                message: text ?? '',
                                child: text == null
                                    ? hint ??
                                        const Text('Selecciona',
                                            style: TextStyle(
                                                color: AppColors.slate))
                                    : Text(text,
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: Theme.of(context)
                                            .textTheme
                                            .bodyLarge
                                            ?.copyWith(
                                                fontWeight: FontWeight.w500)))),
                        const SizedBox(width: 10),
                        Tooltip(
                            message: _searchable
                                ? 'Buscar opciones'
                                : 'Ver opciones',
                            child: Container(
                                padding: const EdgeInsets.all(5),
                                decoration: BoxDecoration(
                                    color: AppColors.primarySoft,
                                    borderRadius: BorderRadius.circular(8)),
                                child: Icon(
                                    _searchable
                                        ? Icons.search
                                        : Icons.unfold_more_rounded,
                                    color: enabled
                                        ? AppColors.primary
                                        : AppColors.slate,
                                    size: 20))),
                      ])),
                )));
      });
}

// Keep a controlled value synchronized without resetting validation on rebuild.
class _SelectFormField<T> extends FormField<T> {
  const _SelectFormField(
      {required this.value, required super.builder, super.validator})
      : super(initialValue: value);
  final T? value;
  @override
  FormFieldState<T> createState() => _SelectFormFieldState<T>();
}

class _SelectFormFieldState<T> extends FormFieldState<T> {
  @override
  void didUpdateWidget(covariant _SelectFormField<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    final current = widget as _SelectFormField<T>;
    if (oldWidget.value != current.value) setValue(current.value);
  }
}

class _OptionsSheet<T> extends StatefulWidget {
  const _OptionsSheet(
      {required this.items,
      required this.label,
      required this.selected,
      required this.labelOf,
      required this.searchable});
  final List<DropdownMenuItem<T>> items;
  final String label;
  final T? selected;
  final String Function(DropdownMenuItem<T>) labelOf;
  final bool searchable;
  @override
  State<_OptionsSheet<T>> createState() => _OptionsSheetState<T>();
}

class _OptionsSheetState<T> extends State<_OptionsSheet<T>> {
  String query = '';
  @override
  Widget build(BuildContext context) {
    final options = widget.items
        .where((item) => widget
            .labelOf(item)
            .toLowerCase()
            .contains(query.trim().toLowerCase()))
        .toList();
    final media = MediaQuery.of(context);
    final height =
        (media.size.height - media.viewInsets.bottom - media.padding.vertical) *
            .78;
    return Padding(
        padding: EdgeInsets.only(bottom: media.viewInsets.bottom),
        child: SizedBox(
            height: height,
            child: CustomScrollView(
                keyboardDismissBehavior:
                    ScrollViewKeyboardDismissBehavior.onDrag,
                slivers: [
                  SliverToBoxAdapter(
                      child: Padding(
                          padding: const EdgeInsets.fromLTRB(20, 0, 12, 12),
                          child: Row(children: [
                            Expanded(
                                child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                  Text(widget.label,
                                      style: Theme.of(context)
                                          .textTheme
                                          .titleLarge),
                                  Text('${options.length} opciones',
                                      style: const TextStyle(
                                          color: AppColors.slate)),
                                ])),
                            IconButton(
                                tooltip: 'Cerrar selector',
                                onPressed: () => Navigator.pop(context),
                                icon: const Icon(Icons.close)),
                          ]))),
                  if (widget.searchable)
                    SliverToBoxAdapter(
                        child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 20),
                            child: TextField(
                                decoration: const InputDecoration(
                                    labelText: 'Buscar',
                                    prefixIcon: Icon(Icons.search)),
                                onChanged: (text) =>
                                    setState(() => query = text)))),
                  const SliverToBoxAdapter(child: SizedBox(height: 12)),
                  if (options.isEmpty)
                    const SliverToBoxAdapter(
                        child: Center(child: Text('Sin coincidencias')))
                  else
                    SliverPadding(
                        padding: const EdgeInsets.fromLTRB(12, 0, 12, 16),
                        sliver: SliverList(
                            delegate:
                                SliverChildBuilderDelegate((context, index) {
                          final item = options[index];
                          final label = widget.labelOf(item);
                          final parts = label.split(' - ');
                          final selected = item.value == widget.selected;
                          return Padding(
                              padding: const EdgeInsets.only(bottom: 6),
                              child: Material(
                                  color: selected
                                      ? AppColors.primarySoft
                                      : Colors.transparent,
                                  borderRadius: BorderRadius.circular(14),
                                  child: ListTile(
                                      key: ValueKey(
                                          'select-option-${item.value}'),
                                      contentPadding: const EdgeInsets.symmetric(
                                          horizontal: 14, vertical: 5),
                                      shape: RoundedRectangleBorder(
                                          borderRadius:
                                              BorderRadius.circular(14),
                                          side: BorderSide(
                                              color: selected
                                                  ? AppColors.primary
                                                      .withOpacity(.25)
                                                  : AppColors.line
                                                      .withOpacity(.6))),
                                      title: Text(parts.first,
                                          style: const TextStyle(
                                              fontWeight: FontWeight.w600)),
                                      subtitle: parts.length > 1
                                          ? Text(parts.skip(1).join(' - '))
                                          : null,
                                      trailing:
                                          Icon(selected ? Icons.check_circle : Icons.radio_button_unchecked, color: selected ? AppColors.primary : AppColors.slate, size: 22),
                                      selected: selected,
                                      enabled: item.enabled,
                                      onTap: () => Navigator.pop(context, item))));
                        }, childCount: options.length))),
                ])));
  }
}
