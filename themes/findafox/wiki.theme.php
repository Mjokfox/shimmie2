<?php

declare(strict_types=1);

namespace Shimmie2;

use function MicroHTML\{A, BR, DIV, P, emptyHTML};

class CustomWikiTheme extends WikiTheme
{
    public function display_page(WikiPage $wiki_page, ?WikiPage $nav_page = null): void
    {
        if (!$wiki_page->exists) {
            Ctx::$page->set_code(404);
        }

        Ctx::$page->set_title($wiki_page->title);
        $this->display_navigation();
        $this->display_nav_page($nav_page);
        $this->display_recent_sidebar();
        Ctx::$page->add_block(new Block($wiki_page->title, $this->create_display_html($wiki_page)));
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
            $html->appendChild(DIV(A(["href" => make_link("wiki/$title")], $title)));
        }
        Ctx::$page->set_title("Wiki page list");
        $this->display_nav_page($nav_page);
        $this->display_recent_sidebar();
        Ctx::$page->add_block(new Block("All Wiki Pages", $html));
    }

    public function display_nav_page(?WikiPage $nav_page = null): void
    {
        if (is_null($nav_page)) {
            return;
        }
        $nav_html = format_text($nav_page->body);

        // only the admin can edit the sidebar
        if (Ctx::$user->can(WikiPermission::ADMIN)) {
            $link = A(["href" => make_link("wiki/wiki:sidebar/edit")], "Edit");
            $nav_html = emptyHTML(
                $nav_html,
                P("(", $link, ")")
            );
        }

        Ctx::$page->add_block(new Block("Navigation", $nav_html, "left", 20));
    }

    public function display_recent_sidebar(): void
    {
        $rows = Ctx::$database->get_all(
            "SELECT title, date
            FROM wiki_pages
            WHERE id IN (
                SELECT MAX(id)
                FROM wiki_pages
                GROUP BY title
            )
            ORDER BY id DESC
            LIMIT 10"
        );
        $now = time();
        $rows = array_filter($rows, fn ($r) => $now - strtotime($r["date"]) < 2678400);
        if (empty($rows)) {
            return;
        }

        $html = emptyHTML();
        foreach ($rows as $row) {
            $title = $row["title"];
            $html->appendChild(
                A(
                    ["href" => make_link("wiki/$title")],
                    ucfirst("$title ")
                ),
                SHM_DATE($row["date"]),
                BR(),
            );
        }
        Ctx::$page->add_block(new Block("Recent wiki changes", $html, "left", 21));
    }
}
