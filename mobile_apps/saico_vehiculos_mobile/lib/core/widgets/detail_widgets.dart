import 'package:flutter/material.dart';
import '../theme/app_colors.dart';
import 'app_card.dart';

class SectionCard extends StatelessWidget {
  const SectionCard(
      {super.key,
      required this.title,
      required this.icon,
      required this.children});
  final String title;
  final IconData icon;
  final List<Widget> children;
  @override
  Widget build(BuildContext context) => AppCard(
          child:
              Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Container(
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                  color: AppColors.primarySoft,
                  borderRadius: BorderRadius.circular(10)),
              child: Icon(icon, size: 20, color: AppColors.primary)),
          const SizedBox(width: 12),
          Expanded(
              child: Text(title,
                  style: Theme.of(context)
                      .textTheme
                      .titleMedium
                      ?.copyWith(fontWeight: FontWeight.w600))),
        ]),
        const SizedBox(height: 16),
        ...children,
      ]));
}

class DetailField extends StatelessWidget {
  const DetailField(
      {super.key,
      required this.label,
      required this.value,
      this.emphasized = false});
  final String label;
  final String value;
  final bool emphasized;
  @override
  Widget build(BuildContext context) => Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label,
            style: Theme.of(context)
                .textTheme
                .bodySmall
                ?.copyWith(color: AppColors.slate)),
        const SizedBox(height: 4),
        SelectableText(value,
            style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                color: AppColors.ink,
                fontWeight: emphasized ? FontWeight.w600 : FontWeight.w500)),
      ]));
}

class DetailGrid extends StatelessWidget {
  const DetailGrid({super.key, required this.children});
  final List<Widget> children;
  @override
  Widget build(BuildContext context) =>
      LayoutBuilder(builder: (context, constraints) {
        final wide = constraints.maxWidth >= 500 &&
            MediaQuery.textScalerOf(context).scale(14) < 23;
        return Wrap(spacing: 20, runSpacing: 4, children: [
          for (final child in children)
            SizedBox(
                width: wide
                    ? (constraints.maxWidth - 20) / 2
                    : constraints.maxWidth,
                child: child),
        ]);
      });
}

class ActionTile extends StatelessWidget {
  const ActionTile(
      {super.key,
      required this.title,
      required this.subtitle,
      required this.icon,
      required this.onTap});
  final String title;
  final String subtitle;
  final IconData icon;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => AppCard(
      padding: EdgeInsets.zero,
      child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(20),
          child: Padding(
              padding: const EdgeInsets.all(16),
              child: Row(children: [
                Container(
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                        color: AppColors.primarySoft,
                        borderRadius: BorderRadius.circular(12)),
                    child: Icon(icon, color: AppColors.primary, size: 23)),
                const SizedBox(width: 12),
                Expanded(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                      Text(title,
                          style: Theme.of(context)
                              .textTheme
                              .titleSmall
                              ?.copyWith(fontWeight: FontWeight.w600)),
                      const SizedBox(height: 3),
                      Text(subtitle,
                          style: Theme.of(context)
                              .textTheme
                              .bodySmall
                              ?.copyWith(color: AppColors.slate)),
                    ])),
                const SizedBox(width: 8),
                const Icon(Icons.chevron_right,
                    color: AppColors.slate, size: 20),
              ]))));
}
