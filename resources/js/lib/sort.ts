/** The order of a list as the server knows it: the name of a column, with a minus for the largest or newest first. */
export type Sorting = {
    sort: string;
    onSort: (sort: string) => void;
};

export const isDescending = (sort: string) => sort.startsWith('-');
export const columnOf = (sort: string) => sort.replace('-', '');
/** What a click on the title of a column asks for: its usual order first, and then the other way round. */
export const nextSort = (sort: string, first: string) =>
    sort === first ? (isDescending(first) ? columnOf(first) : `-${first}`) : first;
