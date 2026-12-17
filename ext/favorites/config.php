<?php

declare(strict_types=1);

namespace Shimmie2;

class FavoritesUserConfig extends UserConfigGroup
{
    public const KEY = "favorites";

    #[ConfigMeta("Hide my favorites ", ConfigType::BOOL, default: false)]
    public const HIDE_FAVORITES = "favorites_hidden";
}
