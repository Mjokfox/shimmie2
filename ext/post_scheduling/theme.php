<?php

declare(strict_types=1);

namespace Shimmie2;

use function MicroHTML\{A, B, DIV, IMG, INPUT, TABLE, TEXTAREA, emptyHTML, joinHTML};

class PostSchedulingTheme extends Themelet
{
    public function display_admin_block(int $count): void
    {
        $html = emptyHTML(
            "Current posts in queue: ",
            B($count),
            A(["href" => make_link("post_schedule/list")], " Show")
        );
        Ctx::$page->add_block(new Block("Post scheduling", $html));
    }

    /**
     * @param array{post: Post, meta: mixed[], failed: ?string}[] $posts_metadata
     */
    public function display_scheduled_posts(array $posts_metadata): void
    {
        $html = DIV(["class" => "scheduled-post-list"]);
        if (count($posts_metadata) <= 0) {
            $html->appendChild("No posts queued");
        }
        foreach ($posts_metadata as $value) {
            $post = $value['post'];
            $metadata = $value['meta'];
            krsort($metadata);
            $parts = emptyHTML();

            $owner = $post->get_owner();
            $date = SHM_DATE($post->posted);
            $ip = Ctx::$user->can(IPBanPermission::VIEW_IP) ? emptyHTML(" (", SHM_IP($post->owner_ip, "Post posted {$post->posted}"), ")") : null;
            $parts->appendChild(SHM_POST_INFO(
                "Uploader",
                emptyHTML(A(["class" => "username", "href" => make_link("user/$owner->name")], $owner->name), $ip, ", ", $date)
            ));

            foreach ($metadata as $name => $data) {
                switch ($name) {
                    case 'tags':
                        $tags = Tag::explode($data ?? "");
                        $tag_links = [];
                        foreach ($tags as $tag) {
                            $tag_links[] = $this->build_tag($tag);
                        }
                        $parts->appendChild(SHM_POST_INFO("Tags", joinHTML(", ", $tag_links)));
                        break;
                    case 'source':
                        $parts->appendChild(SHM_POST_INFO(
                            "Source",
                            DIV(
                                ["style" => "overflow: hidden; white-space: nowrap; max-width: 350px; text-overflow: ellipsis;"],
                                $data
                            )
                        ));
                        break;
                    case "rating":
                        $parts->appendChild(SHM_POST_INFO("Rating", Ratings::rating_to_human($data)));
                        break;
                    default:
                        $parts->appendChild(SHM_POST_INFO(ucfirst($name), $data));
                        break;
                }
            }
            $is_failed = !is_null($value["failed"]);
            if ($is_failed) {
                $parts->appendChild(SHM_POST_INFO("Failed reason", $value["failed"]));
            }
            $html->appendChild(DIV(
                ["class" => "scheduled-post" . ($is_failed ? " schedule-failed" : "")],
                DIV(
                    ["class" => "schedule-image"],
                    IMG(["src" => make_link(PostSchedulingConfig::BASE . "/{$post->hash}/$post->filename")])
                ),
                DIV(
                    ["class" => "schedule-info"],
                    TABLE(
                        ["class" => "image_info form infomode-view"],
                        $parts,
                    ),
                    DIV(
                        ["class" => "schedule-actions"],
                        SHM_FORM(
                            make_link("post_schedule/edit/$post->id"),
                            method: 'GET',
                            children: [SHM_SUBMIT("Edit")]
                        ),
                        SHM_SIMPLE_FORM(
                            make_link("post_schedule/force"),
                            INPUT(["name" => "id", "value" => $post->id, "type" => "hidden"]),
                            SHM_SUBMIT("Post now")
                        ),
                        SHM_SIMPLE_FORM(
                            make_link("post_schedule/remove"),
                            INPUT(["name" => "id", "value" => $post->id, "type" => "hidden"]),
                            SHM_SUBMIT("Delete")
                        )
                    )
                ),
            ));
        }
        Ctx::$page->add_block(new Block(null, $html, 'main'));
        Ctx::$page->set_title('scheduled posts');
    }

    /**
     * @param array<string, string> $metadata
     */
    public function display_editor(int $id, array $metadata): void
    {
        krsort($metadata);

        $parts = emptyHTML();
        foreach ($metadata as $name => $data) {
            switch ($name) {
                case "rating":
                    $parts->appendChild(SHM_POST_INFO("Rating", SHM_SELECT("rating", Ratings::get_ratings_dict(), [$data], true)));
                    break;
                case "description":
                    $parts->appendChild(SHM_POST_INFO("Description", TEXTAREA(["name" => "description"], $data)));
                    break;
                case "tags":
                    $parts->appendChild(SHM_POST_INFO(ucfirst($name), INPUT(["name" => $name, "type" => "text", "value" => $data, "class" => "autocomplete_tags"])));
                    break;
                default:
                    $parts->appendChild(SHM_POST_INFO(ucfirst($name), INPUT(["name" => $name, "type" => "text", "value" => $data])));
                    break;
            }
        }
        $form = SHM_SIMPLE_FORM(
            make_link("post_schedule/edit"),
            INPUT(["type" => "hidden", "name" => "id", "value" => $id]),
            TABLE(["class" => "image_info form infomode-view"], $parts),
            SHM_SUBMIT("Submit")
        );
        Ctx::$page->add_block(new Block("Editing schedule post $id", $form));
    }
}
