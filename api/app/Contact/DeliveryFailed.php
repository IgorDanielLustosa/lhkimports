<?php

namespace App\Contact;

use RuntimeException;

/** O provedor não aceitou a mensagem. O texto é um motivo curto, sem número nem chave. */
class DeliveryFailed extends RuntimeException {}
