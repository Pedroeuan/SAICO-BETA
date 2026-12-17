import 'package:flutter/material.dart';

class EvidenceGallery extends StatelessWidget {
  const EvidenceGallery({super.key, required this.urls});
  final List<String> urls;
  @override
  Widget build(BuildContext context) {
    if (urls.isEmpty) return const Text('Sin evidencias registradas.');
    return LayoutBuilder(builder: (context, constraints) {
      final columns = constraints.maxWidth < 320
          ? 2
          : constraints.maxWidth < 600
              ? 3
              : 4;
      final width = (constraints.maxWidth - (columns - 1) * 10) / columns;
      return Wrap(spacing: 10, runSpacing: 10, children: [
        for (var i = 0; i < urls.length; i++)
          SizedBox(
              width: width,
              child: Semantics(
                  button: true,
                  label: 'Abrir evidencia ${i + 1}',
                  child: InkWell(
                      onTap: () => showDialog<void>(
                          context: context,
                          builder: (_) =>
                              _EvidenceViewer(urls: urls, initial: i)),
                      borderRadius: BorderRadius.circular(12),
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            ClipRRect(
                                borderRadius: BorderRadius.circular(12),
                                child: AspectRatio(
                                    aspectRatio: 1.2,
                                    child: _image(urls[i], BoxFit.cover))),
                            const SizedBox(height: 4),
                            Text('Foto ${i + 1}',
                                style: Theme.of(context).textTheme.bodySmall),
                          ])))),
      ]);
    });
  }
}

Widget _image(String url, BoxFit fit) => Image.network(url,
    fit: fit,
    loadingBuilder: (context, child, progress) => progress == null
        ? child
        : const Center(child: CircularProgressIndicator(strokeWidth: 2)),
    errorBuilder: (_, __, ___) => const ColoredBox(
        color: Color(0xFFEAF0F7),
        child: Center(
            child: Tooltip(
                message: 'Imagen no disponible',
                child: Icon(Icons.image_not_supported_outlined,
                    color: Color(0xFF5A6B7B))))));

class _EvidenceViewer extends StatefulWidget {
  const _EvidenceViewer({required this.urls, required this.initial});
  final List<String> urls;
  final int initial;
  @override
  State<_EvidenceViewer> createState() => _EvidenceViewerState();
}

class _EvidenceViewerState extends State<_EvidenceViewer> {
  late final PageController controller =
      PageController(initialPage: widget.initial);
  late int index = widget.initial;
  @override
  void dispose() {
    controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Dialog.fullscreen(
          child: SafeArea(
              child: Column(children: [
        Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Row(children: [
              IconButton(
                  tooltip: 'Cerrar',
                  icon: const Icon(Icons.close),
                  onPressed: () => Navigator.pop(context)),
              Expanded(
                  child: Text('Evidencia ${index + 1} de ${widget.urls.length}',
                      style: Theme.of(context).textTheme.titleMedium)),
            ])),
        Expanded(
            child: PageView.builder(
                controller: controller,
                itemCount: widget.urls.length,
                onPageChanged: (value) => setState(() => index = value),
                itemBuilder: (_, i) => InteractiveViewer(
                    minScale: 1,
                    maxScale: 4,
                    child: Center(
                        child: _image(widget.urls[i], BoxFit.contain))))),
        Row(mainAxisAlignment: MainAxisAlignment.center, children: [
          IconButton(
              tooltip: 'Anterior',
              onPressed:
                  index == 0 ? null : () => controller.jumpToPage(index - 1),
              icon: const Icon(Icons.chevron_left)),
          Text('${index + 1} / ${widget.urls.length}'),
          IconButton(
              tooltip: 'Siguiente',
              onPressed: index == widget.urls.length - 1
                  ? null
                  : () => controller.jumpToPage(index + 1),
              icon: const Icon(Icons.chevron_right)),
        ]),
      ])));
}
