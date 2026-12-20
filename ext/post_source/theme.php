<?php

declare(strict_types=1);

namespace Shimmie2;

use function MicroHTML\{A, DIV, INPUT, TD, TEXTAREA, TH, TR, emptyHTML};

use MicroHTML\HTMLElement;

class PostSourceTheme extends Themelet
{
    public function mss_html(string $terms): HTMLElement
    {
        return SHM_SIMPLE_FORM(
            make_link("tag_edit/mass_source_set"),
            INPUT(["type" => "hidden", "name" => "tags", "value" => $terms]),
            INPUT(["type" => "text", "name" => "source", "value" => '']),
            INPUT(["type" => "submit", "value" => "Set Source For All", "data-shm-confirm" => "This will mass-edit all sources on the page.\nAre you sure you want to do this?"])
        );
    }

    public function get_source_editor_html(Post $image): HTMLElement
    {
        return SHM_POST_INFO(
            "Source",
            DIV(
                ["class" => "source-info"],
                $this->format_source($image->get_source())
            ),
            Ctx::$user->can(PostSourcePermission::EDIT_IMAGE_SOURCE) ? TEXTAREA(["name" => "source"], $image->get_source()) : null,
            link: SourceHistoryInfo::is_enabled() ? make_link("source_history/{$image->id}") : null,
        );
    }

    protected function format_source(?string $mixed_sources = null): HTMLElement
    {
        if (!empty($mixed_sources)) {
            $sources = explode("\n", $mixed_sources);
            $links = emptyHTML();
            foreach ($sources as $source) {
                $link_url = str_contains($source, "://") ? $source : "https://$source";

                if (str_starts_with($link_url, "http://") || str_starts_with($link_url, "https://")) {
                    $proto_domain = explode("://", $link_url);
                    $h_source = $proto_domain[1];
                    if (str_ends_with($h_source, "/")) {
                        $h_source = substr($h_source, 0, -1);
                    }
                    $links->appendChild(A(["href" => $link_url], $h_source));
                } else {
                    $links->appendChild($source);
                }
            }
            return $links;
        }
        return emptyHTML("Unknown");
    }

    public function get_upload_common_html(): HTMLElement
    {
        return TR(
            TH(["width" => "20"], "Common Source"),
            TD(["colspan" => "6"], INPUT(["name" => "source", "type" => "text", "placeholder" => "https://..."]))
        );
    }

    public function get_upload_specific_html(string $suffix): HTMLElement
    {
        return TD(
            ["class" => "upload-source"],
            INPUT([
                "type" => "text",
                "name" => "source{$suffix}",
                "value" => null,
                "onFocus" => 'PostSource.trigger(this)'
            ])
        );
    }

    public function render_source_input(): HTMLElement
    {
        return INPUT([
            "type" => "text",
            "name" => "bulk_source",
            "placeholder" => "Enter source here"
        ]);
    }
}
