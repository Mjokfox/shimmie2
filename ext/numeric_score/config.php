<?php

declare(strict_types=1);

namespace Shimmie2;

class NumericScoreUserConfig extends UserConfigGroup
{
    public const KEY = "numeric_score";

    #[ConfigMeta("Hide my upvotes ", ConfigType::BOOL, default: false)]
    public const HIDE_UPVOTES = "votes_up_hidden";

    #[ConfigMeta("Hide my downvotes ", ConfigType::BOOL, default: false)]
    public const HIDE_DOWVOTES = "votes_down_hidden";
}
