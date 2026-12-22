<?php
/*
 * A sum written the way a till prints it: one line per amount, the sign it
 * enters the sum with, and the result under a rule. Nothing on the page is
 * a figure without the sum that produced it.
 * 
 * $caption  what the sum works out, for a screen reader
 * $rows     list of:
 * sign    '', '+', '−', '×', '÷', '='
 * label   what the amount is
 * how     where it comes from, in one line (optional)
 * amount  already formatted
 * key     colour of the matching slice of the bar beside it (optional)
 * result  true on a line that closes a sum
 * final   true on the line the whole receipt is about
 */
?>
<?php $spoken = ['+' => 'plus', '−' => 'minus', '×' => 'times', '÷' => 'divided by', '=' => 'equals']; ?>
<table class="receipt">
    <caption class="sr-only"><?= $this->e($caption) ?></caption>
    <tbody>
        <?php foreach ($rows as $row): ?>
            <tr class="<?= $this->classes(['is-result' => ! empty($row['result']), 'is-final' => ! empty($row['final'])]) ?>">
                <th scope="row">
                    <span class="receipt-label">
                        <?php if (! empty($row['key'])): ?>
                            <span class="swatch k-<?= $this->e($row['key']) ?>" aria-hidden="true"></span>
                        <?php endif ?>
                        <?= $this->e($row['label']) ?>
                    </span>
                    <?php if (! empty($row['how'])): ?>
                        <small><?= $this->e($row['how']) ?></small>
                    <?php endif ?>
                </th>
                <td>
                    <?php if (($row['sign'] ?? '') !== ''): ?>
                        <span class="receipt-sign" aria-hidden="true"><?= $this->e($row['sign']) ?></span>
                        <span class="sr-only"><?= $this->e($spoken[$row['sign']] ?? '') ?></span>
                    <?php endif ?>
                    <span class="receipt-amount"><?= $this->e($row['amount']) ?></span>
                </td>
            </tr>
        <?php endforeach ?>
    </tbody>
</table>
