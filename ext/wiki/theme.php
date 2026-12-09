<?php

declare(strict_types=1);

namespace Shimmie2;

use Jfcherng\Diff\{DiffHelper};

use function MicroHTML\{A, B, BR, DIV, EM, HR, INPUT, P, TABLE, TD, TEXTAREA, TH, TR, emptyHTML, rawHTML};

use MicroHTML\HTMLElement;

/**
 * @phpstan-import-type WikiPageRow from WikiPage
 */
class WikiTheme extends Themelet
{
    /**
     * Show a page.
     *
     * $wiki_page The wiki page, has ->title and ->body
     * $nav_page A wiki page object with navigation, has ->body
     */
    public function display_page(WikiPage $wiki_page, ?WikiPage $nav_page = null): void
    {
        $nav_html = format_text(is_null($nav_page) ? '' : $nav_page->body);

        // only the admin can edit the sidebar
        if (Ctx::$user->can(WikiPermission::ADMIN)) {
            $link = A(["href" => make_link("wiki/wiki:sidebar/edit")], "Edit");
            $nav_html = emptyHTML(
                $nav_html,
                P("(", $link, ")")
            );
        }

        $page = Ctx::$page;
        if (!$wiki_page->exists) {
            $page->set_code(404);
        }
        $page->set_title($wiki_page->title);
        $this->display_navigation();
        $page->add_block(new Block("Wiki Index", $nav_html, "left", 20));
        $page->add_block(new Block($wiki_page->title, $this->create_display_html($wiki_page)));
    }

    public function display_list_page(?WikiPage $nav_page = null): void
    {
        $titles = Ctx::$database->get_col("
			SELECT DISTINCT title
			FROM wiki_pages
			ORDER BY title ASC
		");
        $html = DIV(["class" => "wiki-all-grid"]);
        foreach ($titles as $title) {
            $html->appendChild(A(["href" => make_link("wiki/$title")], $title));
        }
        Ctx::$page->set_title("Wiki page list");
        Ctx::$page->add_block(new Block("Wiki Index", format_text(is_null($nav_page) ? '' : $nav_page->body), "left", 20));
        Ctx::$page->add_block(new Block("All Wiki Pages", $html));
    }

    public function display_latest_page(int $page_num = 0, ?WikiPage $nav_page = null): void
    {
        $per_page = 25;
        /** @var WikiPageRow[] */
        $rows = Ctx::$database->get_all(
            "SELECT * FROM wiki_pages
            ORDER BY id DESC
            LIMIT :limit OFFSET :offset",
            ['limit' => $per_page, 'offset' => $page_num * $per_page]
        );

        $total_pages = (int) ceil(Ctx::$database->get_one("SELECT COUNT(id) FROM wiki_pages") / $per_page);

        if (empty($rows)) {
            throw new UserError("You went past the last page, $total_pages");
        }

        $html = TABLE(
            ["class" => "zebra"],
            TR(TH("Wiki (revision)"), TH("User"), TH("Date"), TH("Reason"))
        );
        $wikis = array_map(fn ($r) => new WikiPage($r, true), $rows);
        foreach ($wikis as $wiki) {
            $owner = User::by_id_dangerously_cached($wiki->owner_id);
            $html->appendChild(TR(
                TD(
                    A(
                        ["href" => make_link("wiki/$wiki->title", )],
                        $wiki->title
                    ),
                    " (",
                    A(
                        ["href" => make_link("wiki/$wiki->title", ["revision" => (string)$wiki->revision])],
                        $wiki->revision
                    ),
                    ")"
                ),
                TD(A(["href" => make_link("user/$owner->name")], $owner->name)),
                TD(SHM_DATE($wiki->date)),
                TD(EM(["class" => "wiki-reason"], $wiki->reason ?? "(No reason given)"))
            ));
        }

        $this->display_paginator('wiki_latest', null, $page_num + 1, $total_pages);

        Ctx::$page->set_title("Latest Wiki Changes");
        Ctx::$page->add_block(new Block("Wiki Index", format_text(is_null($nav_page) ? '' : $nav_page->body), "left", 20));
        Ctx::$page->add_block(new Block("Latest Wiki Changes", $html));
    }

    /**
     * @param array<array{owner_id: int, date: string, revision: string, body: string, reason: ?string}> $history
     */
    public function display_page_history(string $title, array $history): void
    {
        $table = TABLE(["class" => "zebra"]);
        $length = \count($history);
        foreach ($history as $n => $row) {
            $diff = DIV(["class" => "wiki-changes"]);
            if ($n + 1 < $length) {
                DiffHelper::calculate($history[$n + 1]["body"], $row["body"], "SideBySide");
                $stats = DiffHelper::getStatistics();
                if ($stats["inserted"] > 0) {
                    $diff->appendChild(B(["class" => "wiki-additions"], "(+{$stats["inserted"]})"));
                }
                if ($stats["deleted"] > 0) {
                    $diff->appendChild(B(["class" => "wiki-removals"], "(-{$stats["deleted"]})"));
                }

            } else {
                $diff->appendChild("(0)");
            }

            $owner = User::by_id_dangerously_cached($row['owner_id']);
            $reason = $row['reason'] ?? "No reason given";
            $table->appendChild(TR(
                TD(INPUT([
                    "type" => "radio",
                    "name" => "r1",
                    "value" => $row['revision'],
                    "checked" => $n === 1,
                    "required" => true,
                ])),
                TD(INPUT([
                    "type" => "radio",
                    "name" => "r2",
                    "value" => $row['revision'],
                    "checked" => $n === 0,
                    "required" => true,
                ])),
                TD(A(
                    ["href" => make_link("wiki/$title", ["revision" => $row['revision']])],
                    $row['revision']
                )),
                TD(SHM_DATE($row['date']), $diff, EM(["class" => "wiki-reason"], "($reason)")),
                TD(A(["href" => make_link("user/$owner->name")], $owner->name))
            ));
        }
        $html = SHM_FORM(
            method: "GET",
            action: make_link("wiki/$title/diff"),
            children: [
                $table,
                SHM_SUBMIT("Compare Revisions", ["class" => "setupsubmit"]),
            ],
        );
        Ctx::$page->set_title($title);
        $this->display_navigation();
        Ctx::$page->add_block(new Block($title, $html));
    }

    public function display_page_editor(WikiPage $wiki_page): void
    {
        Ctx::$page->set_title($wiki_page->title);
        $this->display_navigation();
        Ctx::$page->add_block(new Block("Editor", $this->create_edit_html($wiki_page)));
    }

    public function display_page_diff(string $title, WikiPage $page1, WikiPage $page2): void
    {
        Ctx::$page->set_title("Diff for $title");
        $this->display_navigation();
        $diff_html = DiffHelper::calculate($page1->body, $page2->body, "SideBySide");

        Ctx::$page->add_block(new Block("Diff for $title", rawHTML($diff_html)));
    }

    protected function create_edit_html(WikiPage $page): HTMLElement
    {
        $lock = Ctx::$user->can(WikiPermission::ADMIN) ?
            emptyHTML(
                BR(),
                "Lock page: ",
                INPUT(["type" => "checkbox", "name" => "lock", "checked" => $page->is_locked()])
            ) :
            emptyHTML();

        $u_title = url_escape($page->title);
        $reason = $page->exists ? INPUT(["type" => "text", "name" => "reason", "placeholder" => "Reason for edit"]) : null;
        return SHM_SIMPLE_FORM(
            make_link("wiki/$u_title/save"),
            TEXTAREA(["name" => "body", "class" => "wiki-edit-body formattable", "rows" => 20], $page->exists ? $page->body : ""),
            $lock,
            BR(),
            $reason,
            SHM_SUBMIT("Save", ["class" => "setupsubmit"])
        );
    }

    protected function format_wiki_page(WikiPage $page): HTMLElement
    {
        $database = Ctx::$database;

        $text = "{body}";

        // if this is a tag page, add tag info
        $tag = $database->get_one("SELECT tag FROM tags WHERE tag = :tag", ["tag" => $page->title]);
        if (!is_null($tag)) {
            $text = Ctx::$config->get(WikiConfig::TAG_PAGE_TEMPLATE);

            $text = str_replace("{tag}", $tag, $text);

            if (AliasEditorInfo::is_enabled()) {
                $aliases = AliasEditor::get_aliases_to($tag);

                if (!empty($aliases)) {
                    $text = str_replace("{aliases}", implode(", ", $aliases), $text);
                } else {
                    $text = str_replace("{aliases}", Ctx::$config->get(WikiConfig::EMPTY_TAGINFO), $text);
                }
            }

            if (AutoTaggerInfo::is_enabled()) {
                $auto_tags = AutoTagger::get_additional_tags_for($tag);

                if (!empty($auto_tags)) {
                    $text = str_replace("{autotags}", implode(", ", $auto_tags), $text);
                } else {
                    $text = str_replace("{autotags}", Ctx::$config->get(WikiConfig::EMPTY_TAGINFO), $text);
                }
            }
        }

        $text = str_replace("{body}", $page->body, $text);

        return format_text($text);
    }

    protected function create_display_html(WikiPage $page): HTMLElement
    {
        $u_title = url_escape($page->title);
        $owner = $page->get_owner();
        $revisions_enabled = Ctx::$config->get(WikiConfig::ENABLE_REVISIONS);

        $formatted_body = self::format_wiki_page($page);

        $edit = DIV(["class" => "wiki-tools"]);
        if (Wiki::can_edit(Ctx::$user, $page)) {
            $edit->appendChild(SHM_SIMPLE_FORM(
                make_link("wiki/$u_title/edit"),
                INPUT(["type" => "submit", "value" => $page->exists ? "Edit" : "Create", "style" => "padding: 0px 2em"])
            ));
        }
        if (Ctx::$user->can(WikiPermission::ADMIN) && $page->exists) {
            $edit->appendChild(DIV(
                ["class" => "wiki-admin-tools"],
                SHM_POST_LINK(
                    make_link("wiki/$u_title/delete_revision"),
                    ["revision" => $page->revision],
                    "Delete current revision",
                    "Are you sure you want to delete this revision?",
                ),
                SHM_POST_LINK(
                    make_link("wiki/$u_title/delete_all"),
                    [],
                    "Delete all revisions",
                    "This will delete ALL history from this wiki page, not just the current revision. Are you sure you want to continue?",
                )
            ));
        }

        return DIV(
            ["class" => "wiki-page"],
            $formatted_body,
            HR(),
            $page->exists ? P(
                ["class" => "wiki-footer"],
                $revisions_enabled ? emptyHTML(A(["href" => make_link("wiki/$u_title/history")], "Revision {$page->revision}"), " by ") : null,
                A(["href" => make_link("user/{$owner->name}")], $owner->name),
                ", last edited ",
                SHM_DATE($page->date)
            ) : null,
            $edit
        );
    }
}
