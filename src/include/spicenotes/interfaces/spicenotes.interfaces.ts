/**
 * @module ModuleSpiceNotes
 */

/**
 * a note of a record as the notes api returns it, a top level note carries its replies
 */
export interface SpiceNoteI {
    id: string;
    /** the top level note this one answers, empty for a top level note */
    parent_id: string;
    user_id: string;
    user_name: string;
    /** the image of the record behind the author, else the user image */
    user_image: string;
    /** '1' when the current user may change the note */
    own: string;
    /** UTC timestamp the note was written at */
    date: string;
    text: string;
    /** true when every user may see the note, false for a private note */
    global: boolean;
    /** the replies, oldest first, always empty on a reply */
    replies: SpiceNoteI[];
}

/**
 * what a publisher hands over when the user posts
 */
export interface SpiceNotePublishI {
    text: string;
    /** true when every user may see the note */
    global: boolean;
}
