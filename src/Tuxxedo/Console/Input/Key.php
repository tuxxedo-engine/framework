<?php

/**
 * Tuxxedo Engine
 *
 * This file is part of the Tuxxedo Engine framework and is licensed under
 * the MIT license.
 *
 * Copyright (C) 2026 Kalle Sommer Nielsen <kalle@php.net>
 */

declare(strict_types=1);

namespace Tuxxedo\Console\Input;

enum Key
{
    case UP;
    case DOWN;
    case LEFT;
    case RIGHT;
    case ENTER;
    case ESCAPE;
    case BACKSPACE;
    case TAB;
    case DELETE;
    case INSERT;
    case HOME;
    case END;
    case PAGE_UP;
    case PAGE_DOWN;
    case F1;
    case F2;
    case F3;
    case F4;
    case F5;
    case F6;
    case F7;
    case F8;
    case F9;
    case F10;
    case F11;
    case F12;
}
