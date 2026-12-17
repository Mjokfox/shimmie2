<?php

declare(strict_types=1);

namespace Shimmie2;

class NumericScoreUserConfig extends UserConfigGroup
{
    public const KEY = "numeric_score";

    #[ConfigMeta("Hide my votes ", ConfigType::BOOL, default: false)]
    public const HIDE_VOTES = "votes_hidden";
}
