import 'package:flutter/material.dart';
import 'package:motifnesia_mobile/core/api/api_contract.dart';

class ItemPrice extends StatelessWidget {
  const ItemPrice(this.original, this.total, {super.key});

  final num original;
  final num total;

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    crossAxisAlignment: CrossAxisAlignment.end,
    children: [
      if (original > total)
        Text(
          money(original),
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
            decoration: TextDecoration.lineThrough,
          ),
        ),
      Text(
        money(total),
        style: Theme.of(context).textTheme.titleSmall?.copyWith(
          color: Theme.of(context).colorScheme.primary,
          fontWeight: FontWeight.bold,
        ),
      ),
    ],
  );
}
