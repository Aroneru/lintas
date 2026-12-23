/** One page of a list, as Laravel's paginator sends it. */
export type Paginated<Row> = {
    data: Row[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
