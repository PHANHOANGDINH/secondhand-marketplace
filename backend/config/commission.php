<?php

// Platform commission on each shop's real revenue (items minus the shop's own voucher, minus refunded returns).
// Platform vouchers are paid by the platform: it makes up the discount to the shop. Settled per shop order once
// its return window has passed; the rate in force at settlement is stored on the ledger row, and the fee is taken
// from the shop's deposit at once. The rate, the threshold and the deposit: config/marketplace.php.
return [];
