<?php

declare(strict_types=1);

namespace Shimmie2;

/*
 * SearchTermParseEvent:
 * Signal that a search term needs parsing
 */
class SearchTermParseEvent extends Event
{
    /** @var search-term-string|null */
    public ?string $term = null;
    public bool $negative = false;
    public bool $disjunctive = false;
    /** @var MetadataCondition[] */
    public array $img_conditions = [];
    /** @var TagCondition[] */
    public array $tag_conditions = [];
    /** @var Querylet[] */
    public array $joins = [];
    /** @var literal-string|null */
    public ?string $order = null;

    /**
     * @param string[] $context
     */
    public function __construct(public int $id, ?string $term = null, public array $context = [], public int $disjunctive_group = 0)
    {
        parent::__construct();
        $original_term = $term;

        if ($term !== null) {
            // pull any operands off the start of the search term
            while (!empty($term) && array_key_exists($term[0], Tag::TAG_OPERANDS)) {
                $operand = Tag::TAG_OPERANDS[$term[0]];
                $term = substr($term, 1);
                $this->$operand = true;
            }

            // if the term is in quotes, strip them
            if (str_starts_with($term, '"') && str_ends_with($term, '"')) {
                $term = substr($term, 1, -1);
            }

            // if what's left is empty, it's not a valid search term
            if ($term === "" || $term === "*") {
                throw new InvalidInput("'$original_term' is not a valid search term");
            }
        }

        $this->term = $term;
    }

    public function add_querylet(Querylet $q): void
    {
        $this->add_img_condition(new MetadataCondition($q, !$this->negative, $this->disjunctive));
    }

    public function add_img_condition(MetadataCondition $c): void
    {
        $this->img_conditions[] = $c;
    }

    public function add_tag_condition(TagCondition $c): void
    {
        $this->tag_conditions[] = $c;
    }

    public function add_join(Querylet $q): void
    {
        $this->joins[] = $q;
    }

    /**
     * @return array<string>|null
     */
    public function matches(string $regex): ?array
    {
        $matches = [];
        if (is_null($this->term)) {
            return null;
        }
        if (\Safe\preg_match($regex, $this->term, $matches)) {
            return $matches;
        }
        return null;
    }
}


class PostListBuildingEvent extends Event
{
    /**
     * @param search-term-array $search_terms
     * @param Post[] $images
     */
    public function __construct(
        public array $search_terms,
        public array $images
    ) {
        parent::__construct();
    }
}
