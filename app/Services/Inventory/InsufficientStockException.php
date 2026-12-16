<?php

namespace App\Services\Inventory;

use App\Services\Posting\PostingException;

class InsufficientStockException extends PostingException {}
