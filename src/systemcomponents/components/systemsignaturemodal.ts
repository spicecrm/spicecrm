/**
 * @module SystemComponents
 */
import {Component, ComponentRef, input, output, signal, viewChild, WritableSignal} from '@angular/core';
import {SystemInputSignature} from './systeminputsignature';

/**
 * modal where somebody signs with a finger or a mouse, answering the drawing
 *
 * It keeps nothing: what a signature means is the caller's business - an attachment of a quote,
 * a field of a record, a line in a document - so the modal hands back the drawing and leaves
 * that decision where it belongs.
 */
@Component({
    selector: 'system-signature-modal',
    templateUrl: '../templates/systemsignaturemodal.html',
    standalone: false
})
export class SystemSignatureModal {

    /**
     * the heading it is asked under
     */
    public titleLabel = input<string>('LBL_SIGNATURE');

    /**
     * what it says beneath the heading, empty for no line at all
     *
     * No default: a system component that shipped one would have to ship a label with it, and
     * what to tell somebody about signing depends on what they are signing.
     */
    public hintLabel = input<string>('');

    /**
     * the signature as a png data url, empty where it was closed without one
     */
    public response = output<string>();

    /**
     * the reference the modal service hands over, so the modal can close itself
     */
    public self: ComponentRef<this>;

    /**
     * what has been drawn so far
     */
    public signature: WritableSignal<string> = signal<string>('');

    /**
     * the pad, so the modal can wipe it
     */
    private pad = viewChild<SystemInputSignature>(SystemInputSignature);

    /**
     * wipes the pad
     */
    public clear(): void {
        this.pad()?.clear();
        this.signature.set('');
    }

    /**
     * answers what was drawn and closes
     */
    public keep(): void {
        if (!this.signature()) return;

        this.response.emit(this.signature());
        this.self.destroy();
    }

    /**
     * closes without answering a signature
     */
    public close(): void {
        this.response.emit('');
        this.self.destroy();
    }
}
