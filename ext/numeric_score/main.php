<?php

declare(strict_types=1);

namespace Shimmie2;

use GQLA\{Field, Mutation, Type};

use function MicroHTML\{A, emptyHTML};

#[Type(name: "NumericScoreVote")]
final class NumericScoreVote
{
    public int $image_id;
    public int $user_id;

    #[Field]
    public int $score;

    #[Field]
    public function post(): Post
    {
        return Post::by_id_ex($this->image_id);
    }

    #[Field]
    public function user(): User
    {
        return User::by_id($this->user_id);
    }

    #[Field(extends: "Post")]
    public static function score(Post $post): int
    {
        $database = Ctx::$database;
        if ($post['score'] ?? null) {
            return $post['score'];
        }
        return $database->get_one(
            "SELECT sum(score) FROM numeric_score_votes WHERE image_id=:image_id",
            ['image_id' => $post->id]
        ) ?? 0;
    }

    /**
     * @return NumericScoreVote[]
     */
    #[Field(extends: "Post", type: "[NumericScoreVote!]!")]
    public static function votes(Post $post): array
    {
        $database = Ctx::$database;
        $rows = $database->get_all(
            "SELECT * FROM numeric_score_votes WHERE image_id=:image_id",
            ['image_id' => $post->id]
        );
        $votes = [];
        foreach ($rows as $row) {
            $nsv = new NumericScoreVote();
            $nsv->image_id = $row["image_id"];
            $nsv->user_id = $row["user_id"];
            $nsv->score = $row["score"];
            $votes[] = $nsv;
        }
        return $votes;
    }

    #[Field(extends: "Post", type: "Int!")]
    public static function my_vote(Post $post): int
    {
        return Ctx::$database->get_one(
            "SELECT score FROM numeric_score_votes WHERE image_id=:image_id AND user_id=:user_id",
            ['image_id' => $post->id, "user_id" => Ctx::$user->id]
        ) ?? 0;
    }

    #[Mutation]
    public static function create_vote(int $post_id, int $score): bool
    {
        if (Ctx::$user->can(NumericScorePermission::CREATE_VOTE)) {
            send_event(new NumericScoreSetEvent($post_id, Ctx::$user, $score));
            return true;
        }
        return false;
    }
}

final class NumericScoreSetEvent extends Event
{
    public int $new_score = 0;
    public function __construct(
        public int $image_id,
        public User $user,
        public int $score
    ) {
        if (!in_array($score, [-1, 0, 1])) {
            throw new InvalidInput("Invalid score: must be -1, 0, or 1");
        }
        parent::__construct();
    }
}

/** @extends Extension<NumericScoreTheme> */
final class NumericScore extends Extension
{
    public const KEY = "numeric_score";

    #[EventListener]
    public function onLogSiteMetrics(LogSiteMetricsEvent $event): void
    {
        $counts = [1 => 0, -1 => 0];
        $pairs = Ctx::$database->get_pairs("SELECT score, COUNT(*) FROM numeric_score_votes GROUP BY score");
        foreach ($pairs as $score => $count) {
            $counts[(int)$score] = (int)$count;
        }
        foreach ($counts as $score => $count) {
            Ctx::$tracer->logGauge(
                "shimmie.site.numeric_score_vote.count",
                $count,
                unit: "{vote}",
                attributes: ["score" => $score],
            );
        }
    }

    #[EventListener]
    public function onInitExt(InitExtEvent $event): void
    {
        Post::$prop_types["numeric_score"] = PostPropType::INT;
    }

    #[EventListener]
    public function onDisplayingPost(DisplayingPostEvent $event): void
    {
        if (Ctx::$user->can(NumericScorePermission::CREATE_VOTE)) {
            $this->theme->get_voter($event->image);
        }
    }

    #[EventListener]
    public function onUserPageBuilding(UserPageBuildingEvent $event): void
    {
        if (Ctx::$user->can(NumericScorePermission::EDIT_OTHER_VOTE)) {
            $this->theme->get_nuller($event->display_user);
        }

        $user_config = $event->display_user->get_config();

        $force_show = Ctx::$user->id === $event->display_user->id || Ctx::$user->can(NumericScorePermission::ADMIN);
        $show_up = $force_show || !$user_config->get(NumericScoreUserConfig::HIDE_UPVOTES);
        $show_down = $force_show || !$user_config->get(NumericScoreUserConfig::HIDE_DOWVOTES);

        if (!$show_up && !$show_down) {
            return;
        }

        $name = $event->display_user->name;
        $part = emptyHTML();
        if ($show_up) {
            $count = Search::count_posts(["upvoted_by=$name"]);
            $part->appendChild(A(["href" => search_link(["upvoted_by=$name"])], "$count Upvotes"));
            if ($show_down) {
                $part->appendChild(" / ");
            }
        }

        if ($show_down) {
            $count = Search::count_posts(["downvoted_by=$name"]);
            $part->appendChild(A(["href" => search_link(["downvoted_by=$name"])], "$count Downvotes"));
        }

        $event->add_part($part);
    }

    #[EventListener]
    public function onPageRequest(PageRequestEvent $event): void
    {
        $database = Ctx::$database;
        $user = Ctx::$user;
        $page = Ctx::$page;

        if ($event->page_matches("numeric_score/votes/{image_id}")) {
            $image_id = $event->get_iarg('image_id');
            $votes = $database->get_all("
                SELECT users.name as username, user_id, score, hidden
				FROM numeric_score_votes
				JOIN users ON numeric_score_votes.user_id=users.id
				WHERE image_id=:image_id
			", ['image_id' => $image_id]);
            $hidden = 0;
            $allow = Ctx::$user->can(NumericScorePermission::ADMIN);
            $html = "<table style='width: 100%;'>";
            foreach ($votes as $vote) {
                if (!$allow && Ctx::$user->id !== $vote['user_id'] && $vote['hidden']) {
                    $hidden++;
                    continue;
                }
                $html .= "<tr><td>";
                $html .= "<a href='".make_link("user/{$vote['username']}")."'>{$vote['username']}</a>";
                $html .= "</td><td width='10'>";
                $html .= $vote['score'];
                $html .= "</td></tr>";
            }
            if ($hidden > 0) {
                $html .=  "<tr><td colspan=2>($hidden hidden)</td></tr>";
            }

            $page->set_data(MimeType::HTML, $html);
        } elseif ($event->page_matches("numeric_score/vote", method: "POST", permission: NumericScorePermission::CREATE_VOTE)) {
            $image_id = int_escape($event->POST->req("image_id"));
            $score = int_escape($event->POST->req("vote"));
            if ($image_id > 0) {
                send_event(new NumericScoreSetEvent($image_id, $user, $score));
            }
            $page->set_redirect(make_link("post/view/$image_id"));
        } elseif ($event->page_matches("numeric_score/votefetch", method: "POST", permission: NumericScorePermission::CREATE_VOTE)) {
            $image_id = int_escape($event->POST->req("image_id"));
            $score = int_escape($event->POST->req("vote"));
            if ($image_id > 0) {
                $NSSE = send_event(new NumericScoreSetEvent($image_id, $user, $score));
                Ctx::$page->set_data(MimeType::TEXT, (string)$NSSE->new_score);
            } else {
                throw new InvalidInput("Post id cannot be 0 or negative");
            }
        } elseif ($event->page_matches("numeric_score/remove_votes_on", method: "POST", permission: NumericScorePermission::EDIT_OTHER_VOTE)) {
            $image_id = int_escape($event->POST->req("image_id"));
            $database->execute(
                "DELETE FROM numeric_score_votes WHERE image_id=:image_id",
                ['image_id' => $image_id]
            );
            $database->execute(
                "UPDATE images SET numeric_score=0 WHERE id=:id",
                ['id' => $image_id]
            );
            $page->set_redirect(make_link("post/view/$image_id"));
        } elseif ($event->page_matches("numeric_score/remove_votes_by", method: "POST", permission: NumericScorePermission::EDIT_OTHER_VOTE)) {
            $this->delete_votes_by(int_escape($event->POST->req('user_id')));
            $page->set_redirect(make_link());
        } elseif ($event->page_matches("popular_by_day") || $event->page_matches("popular_by_month") || $event->page_matches("popular_by_year")) {
            //FIXME: popular_by isn't linked from anywhere
            list($day, $month, $year) = [date("d"), date("m"), date("Y")];

            if ($event->GET->get('day')) {
                $D = (int) $event->GET->get('day');
                $day = clamp($D, 1, 31);
            }
            if ($event->GET->get('month')) {
                $M = (int) $event->GET->get('month');
                $month = clamp($M, 1, 12);
            }
            if ($event->GET->get('year')) {
                $Y = (int) $event->GET->get('year');
                $year = clamp($Y, 1970, 2100);
            }

            $totaldate = $year."/".$month."/".$day;

            if ($database->get_driver_id() === DatabaseDriverID::SQLITE) {
                $sql = "SELECT id FROM images WHERE strftime('%Y', posted) = cast(:year as text)";
                $month = str_pad(strval($month), 2, "0", STR_PAD_LEFT);
                $day = str_pad(strval($day), 2, "0", STR_PAD_LEFT);
            } else {
                $sql = "SELECT id FROM images WHERE EXTRACT(YEAR FROM posted) = :year";
            }
            $args = ["limit" => Ctx::$config->get(IndexConfig::IMAGES), "year" => $year];

            if ($event->page_matches("popular_by_day")) {
                if ($database->get_driver_id() === DatabaseDriverID::SQLITE) {
                    $sql .= " AND strftime('%m', posted) = cast(:month as text) AND strftime('%d', posted) = cast(:day as text)";
                } else {
                    $sql .= " AND EXTRACT(MONTH FROM posted) = :month AND EXTRACT(DAY FROM posted) = :day";
                }
                $args = array_merge($args, ["month" => $month, "day" => $day]);

                $current = date("F jS, Y", \Safe\strtotime($totaldate));
                $before = \Safe\strtotime("-1 day", \Safe\strtotime($totaldate));
                $after = \Safe\strtotime("+1 day", \Safe\strtotime($totaldate));
                $b_dte = make_link("popular_by_day", ["year" => date("Y", $before), "month" => date("m", $before), "day" => date("d", $before)]);
                $f_dte = make_link("popular_by_day", ["year" => date("Y", $after), "month" => date("m", $after), "day" => date("d", $after)]);
            } elseif ($event->page_matches("popular_by_month")) {
                if ($database->get_driver_id() === DatabaseDriverID::SQLITE) {
                    $sql .=	" AND strftime('%m', posted) = cast(:month as text)";
                } else {
                    $sql .=	" AND EXTRACT(MONTH FROM posted) = :month";
                }
                $args = array_merge($args, ["month" => $month]);
                // PHP's -1 month and +1 month functionality break when modifying dates that are on the 31st of the month.
                // See Example #3 on https://www.php.net/manual/en/datetime.modify.php
                // To get around this, set the day to 1 when doing month work.
                $totaldate = $year."/".$month."/01";

                $current = date("F Y", \Safe\strtotime($totaldate));
                $before = \Safe\strtotime("-1 month", \Safe\strtotime($totaldate));
                $after = \Safe\strtotime("+1 month", \Safe\strtotime($totaldate));
                $b_dte = make_link("popular_by_month", ["year" => date("Y", $before), "month" => date("m", $before)]);
                $f_dte = make_link("popular_by_month", ["year" => date("Y", $after), "month" => date("m", $after)]);
            } elseif ($event->page_matches("popular_by_year")) {
                $current = "$year";
                $before = \Safe\strtotime("-1 year", \Safe\strtotime($totaldate));
                $after = \Safe\strtotime("+1 year", \Safe\strtotime($totaldate));
                $b_dte = make_link("popular_by_year", ["year" => date("Y", $before)]);
                $f_dte = make_link("popular_by_year", ["year" => date("Y", $after)]);
            } else {
                // this should never happen due to the fact that the page event is already matched against earlier.
                throw new \UnexpectedValueException("Error: Invalid page event.");
            }
            $sql .= " AND NOT numeric_score=0 ORDER BY numeric_score DESC LIMIT :limit OFFSET 0";

            //filter images by score != 0 + date > limit to max images on one page > order from highest to lowest score
            $ids = $database->get_col($sql, $args);
            $images = Search::get_posts($ids);
            $this->theme->view_popular($images, $current, $b_dte, $f_dte);
        }
    }

    #[EventListener]
    public function onRobotsBuilding(RobotsBuildingEvent $event): void
    {
        // no need to index popular post lists
        $event->add_disallow("popular_by*");
    }

    #[EventListener]
    public function onNumericScoreSet(NumericScoreSetEvent $event): void
    {
        Log::debug("numeric_score", "Rated >>{$event->image_id} as {$event->score}", "Rated Post");
        $event->new_score = $this->add_vote($event->image_id, $event->user, $event->score);
    }

    #[EventListener]
    public function onPostDeletion(PostDeletionEvent $event): void
    {
        Ctx::$database->execute("DELETE FROM numeric_score_votes WHERE image_id=:id", ["id" => $event->image->id]);
    }

    #[EventListener]
    public function onUserDeletion(UserDeletionEvent $event): void
    {
        $this->delete_votes_by($event->id);
    }

    public function delete_votes_by(int $user_id): void
    {
        $image_ids = Ctx::$database->get_col("SELECT image_id FROM numeric_score_votes WHERE user_id=:user_id", ['user_id' => $user_id]);

        if (count($image_ids) === 0) {
            return;
        }

        // vote recounting is pretty heavy, and often hits statement timeouts
        // if you try to recount all the images in one go
        Ctx::$event_bus->set_timeout(null);
        foreach (array_chunk($image_ids, 100) as $chunk) {
            Ctx::$database->execute(
                "DELETE FROM numeric_score_votes WHERE user_id=:user_id AND image_id IN :id_list",
                ['user_id' => $user_id, 'id_list' => $chunk]
            );
            Ctx::$database->execute("
				UPDATE images
				SET numeric_score=COALESCE(
					(
						SELECT SUM(score)
						FROM numeric_score_votes
						WHERE image_id=images.id
					),
					0
				)
				WHERE images.id IN :id_list
			", ['id_list' => $chunk]);
        }
    }

    #[EventListener]
    public function onParseLinkTemplate(ParseLinkTemplateEvent $event): void
    {
        $event->replace('$score', (string)$event->image['numeric_score']);
    }

    #[EventListener]
    public function onHelpPageBuilding(HelpPageBuildingEvent $event): void
    {
        if ($event->key === HelpPages::SEARCH) {
            $event->add_section("Numeric Score", $this->theme->get_help_html());
        }
    }

    #[EventListener]
    public function onSearchTermParse(SearchTermParseEvent $event): void
    {
        if ($matches = $event->matches("/^score(:|<=|<|=|>|>=)(-?\d+)$/i")) {
            $cmp = cmp_escape($matches[1]);
            $event->add_querylet(new Querylet(
                "numeric_score $cmp :score",
                ["score" => int_escape($matches[2])]
            ));
        } elseif ($matches = $event->matches("/^upvoted_by[=:](.*)$/i")) {
            $event->add_querylet($this->build_querylet(User::name_to_id($matches[1]), 1));
        } elseif ($matches = $event->matches("/^downvoted_by[=:](.*)$/i")) {
            $event->add_querylet($this->build_querylet(User::name_to_id($matches[1]), -1));
        } elseif ($matches = $event->matches("/^upvoted_by_id[=:](\d+)$/i")) {
            $event->add_querylet($this->build_querylet(int_escape($matches[1]), 1));
        } elseif ($matches = $event->matches("/^downvoted_by_id[=:](\d+)$/i")) {
            $event->add_querylet($this->build_querylet(int_escape($matches[1]), -1));
        } elseif ($matches = $event->matches("/^order[=:](?:numeric_)?(score)(?:_(desc|asc))?$/i")) {
            $sort = literal_escape(
                isset($matches[2]) ? strtoupper($matches[2]) : "DESC",
                ["ASC", "DESC"]
            );
            $event->order = "images.numeric_score $sort";
        }
    }

    private function build_querylet(int $user_id, int $score): Querylet
    {
        $allow_others = Ctx::$user->id === $user_id || Ctx::$user->can(NumericScorePermission::ADMIN);
        return new Querylet(
            "images.id in (SELECT image_id FROM numeric_score_votes WHERE user_id=:user_id AND score=:score AND (NOT hidden OR :allow))",
            ["score" => $score, "user_id" => $user_id, "allow" => $allow_others]
        );
    }

    #[EventListener]
    public function onTagTermCheck(TagTermCheckEvent $event): void
    {
        if ($event->matches("/^vote[=:](up|down|remove)$/i")) {
            $event->metatag = true;
        }
    }

    #[EventListener]
    public function onTagTermParse(TagTermParseEvent $event): void
    {
        if ($matches = $event->matches("/^vote[=:](up|down|remove)$/")) {
            $score = ($matches[1] === "up" ? 1 : ($matches[1] === "down" ? -1 : 0));
            if (Ctx::$user->can(NumericScorePermission::CREATE_VOTE)) {
                send_event(new NumericScoreSetEvent($event->image_id, Ctx::$user, $score));
            }
        }
    }

    #[EventListener]
    public function onPageSubNavBuilding(PageSubNavBuildingEvent $event): void
    {
        if ($event->parent === "posts") {
            $event->add_nav_link(make_link('popular_by_day'), "Popular by Day");
            $event->add_nav_link(make_link('popular_by_month'), "Popular by Month");
            $event->add_nav_link(make_link('popular_by_year'), "Popular by Year");
        }
    }

    #[EventListener]
    public function onConfigSave(ConfigSaveEvent $event): void
    {
        if (array_key_exists(NumericScoreUserConfig::HIDE_UPVOTES, $event->values)) {
            Ctx::$database->execute(
                "UPDATE numeric_score_votes SET hidden = :hidden WHERE user_id = :user_id AND score=1",
                ["hidden" => $event->values[NumericScoreUserConfig::HIDE_UPVOTES], "user_id" => Ctx::$user->id]
            );
        }
        if (array_key_exists(NumericScoreUserConfig::HIDE_DOWVOTES, $event->values)) {
            Ctx::$database->execute(
                "UPDATE numeric_score_votes SET hidden = :hidden WHERE user_id = :user_id AND score=-1",
                ["hidden" => $event->values[NumericScoreUserConfig::HIDE_DOWVOTES], "user_id" => Ctx::$user->id]
            );
        }
    }

    #[EventListener]
    public function onDatabaseUpgrade(DatabaseUpgradeEvent $event): void
    {
        $database = Ctx::$database;

        if ($this->get_version() < 1) {
            $database->execute("ALTER TABLE images ADD COLUMN numeric_score INTEGER NOT NULL DEFAULT 0");
            $database->execute("CREATE INDEX images__numeric_score ON images(numeric_score)");
            $database->create_table("numeric_score_votes", "
				image_id INTEGER NOT NULL,
				user_id INTEGER NOT NULL,
				score INTEGER NOT NULL,
                hidden BOOLEAN NOT NULL DEFAULT FALSE,
				UNIQUE(image_id, user_id),
				FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE CASCADE,
				FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
			");
            $database->execute("CREATE INDEX numeric_score_votes__user_votes ON numeric_score_votes(user_id, score)");
            $database->execute("CREATE INDEX numeric_score_votes_image_id_idx ON numeric_score_votes(image_id)");
            $database->execute("CREATE INDEX numeric_score_votes_hidden_idx ON numeric_score_votes(hidden)");
            $this->set_version(3);
        }
        if ($this->get_version() < 2) {
            $database->execute("CREATE INDEX numeric_score_votes__user_votes ON numeric_score_votes(user_id, score)");
            $this->set_version(2);
        }

        if ($this->get_version() < 3) {
            $database->execute("ALTER TABLE numeric_score_votes ADD COLUMN hidden BOOLEAN NOT NULL DEFAULT FALSE");
            $database->execute("CREATE INDEX numeric_score_votes_hidden_idx ON numeric_score_votes(hidden)");
            $this->set_version(3);
        }
    }

    private function add_vote(int $image_id, User $user, int $score): int
    {
        $database = Ctx::$database;

        $old_score = $database->get_one(
            "SELECT score FROM numeric_score_votes WHERE image_id=:imageid AND user_id=:userid",
            ["imageid" => $image_id, "userid" => $user->id]
        );
        $hidden = $user->get_config()->get($score === 1 ? NumericScoreUserConfig::HIDE_UPVOTES : NumericScoreUserConfig::HIDE_DOWVOTES);
        if (is_null($old_score)) {
            $database->execute(
                "INSERT INTO numeric_score_votes(image_id, user_id, score, hidden) VALUES(:imageid, :userid, :score, :hidden)",
                ["imageid" => $image_id, "userid" => $user->id, "score" => $score, "hidden" => $hidden]
            );
            $new_score = $score;
        } elseif ($old_score === $score) {
            $database->execute(
                "DELETE FROM numeric_score_votes WHERE image_id=:imageid AND user_id=:userid",
                ["imageid" => $image_id, "userid" => $user->id]
            );
            $new_score = 0;
        } else {
            $database->execute(
                "UPDATE numeric_score_votes SET score = :score, hidden = :hidden WHERE image_id=:imageid AND user_id=:userid",
                ["imageid" => $image_id, "userid" => $user->id, "score" => $score, "hidden" => $hidden]
            );
            $new_score = $score;
        }

        $database->execute(
            "UPDATE images SET numeric_score=(
				COALESCE(
					(SELECT SUM(score) FROM numeric_score_votes WHERE image_id=:imageid),
					0
				)
			) WHERE id=:id
		",
            [
            "imageid" => $image_id,
            "id" => $image_id,
        ]
        );
        return $new_score;
    }
}
