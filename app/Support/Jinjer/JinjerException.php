<?php

namespace App\Support\Jinjer;

use RuntimeException;

/**
 * ジンジャーAPIにつながらない・エラーが返ってきたとき。
 * 画面では「時間をおいてやり直してください」と出す。
 */
class JinjerException extends RuntimeException {}
