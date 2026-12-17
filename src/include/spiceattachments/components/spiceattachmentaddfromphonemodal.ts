/**
 * @module ModuleSpiceAttachments
 */
import {Component, ComponentRef, DestroyRef, effect, ElementRef, inject, input, NgZone, OnDestroy, OnInit, output, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter, mergeMap, switchMap, tap} from 'rxjs/operators';
import QRCodeStyling from 'qr-code-styling';
import {backend} from '../../../services/backend.service';
import {model} from '../../../services/model.service';
import {socket} from '../../../services/socket.service';
import {MobileUploadFileI, MobileUploadRecordI, SocketEventI} from '../../../services/interfaces.service';
import {SpiceAttachmentMobileUploadI} from '../interfaces/spiceattachments.interfaces';

/**
 * the socket namespace the backend reports uploaded files in, with the token as room
 */
const SOCKET_NAMESPACE = 'spiceattachments';

/**
 * shows a QR code opening the mobile upload landing page on another device and hands back every file taken or picked there as the socket reports it, closing once the last file the device sends or all files it takes arrived
 */
@Component({
    selector: 'spice-attachment-add-from-phone-modal',
    templateUrl: '../templates/spiceattachmentaddfromphonemodal.html',
    standalone: false
})
export class SpiceAttachmentAddFromPhoneModal implements OnInit, OnDestroy {

    /**
     * the existing record the files are uploaded for, the record of the opening component when not set
     */
    public record = input<MobileUploadRecordI>();

    /**
     * how many files the other device may upload, 1 to 20
     */
    public maxFiles = input<number>(1);

    /**
     * emits every file uploaded on the other device
     */
    public response = output<MobileUploadFileI>();

    /**
     * reference to the modal itself, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the landing page url of the token, shown as QR code
     */
    public url: WritableSignal<string> = signal<string>('');

    /**
     * the names of the files received so far
     */
    public receivedFiles: WritableSignal<string[]> = signal<string[]>([]);

    /**
     * how many announced files are still being fetched
     */
    public pendingCount: WritableSignal<number> = signal<number>(0);

    /**
     * whether the device announced the last file it sends, so the modal closes once nothing is fetched any more
     */
    private isLastAnnounced: boolean = false;

    /**
     * the element the QR code is drawn into
     */
    private qrContainer = viewChild<ElementRef<HTMLElement>>('qrContainer');

    /**
     * the one-time token, closed again when the modal closes
     */
    private token: string;

    /**
     * sends the requests opening the token, fetching the files and closing the token
     */
    private backend = inject(backend);

    /**
     * the record of the opening component, the record the files are uploaded for unless another one is set
     */
    private model = inject(model);

    /**
     * the socket the backend reports the uploaded files on
     */
    private socket = inject(socket);

    /**
     * ends the subscriptions when the modal closes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * brings the socket events back into the angular zone
     */
    private zone = inject(NgZone);

    /**
     * draws the QR code once the url is known and its container rendered
     */
    private drawQrCode = effect(() => {
        const container = this.qrContainer()?.nativeElement;
        if (!container || !this.url()) return;

        container.innerHTML = '';
        new QRCodeStyling({width: 240, height: 240, type: 'svg', data: this.url(), margin: 4}).append(container);
    });

    /**
     * opens the token, then fetches and hands back every file the socket reports for it
     */
    public ngOnInit(): void {
        const events$ = this.socket.initializeNamespace(SOCKET_NAMESPACE);
        const record = this.record() ?? {module: this.model.module, id: this.model.id};

        this.backend.postRequest('common/spiceattachments/mobileupload', {}, {beanModule: record.module, beanId: record.id, maxFiles: this.maxFiles()}).pipe(
            tap((upload: SpiceAttachmentMobileUploadI) => this.startWaiting(upload)),
            switchMap(() => events$),
            filter((event: SocketEventI) => event.type == 'mobileupload' && event.data?.token == this.token && !!event.data?.fileId),
            tap((event: SocketEventI) => this.zone.run(() => {
                this.pendingCount.update(count => count + 1);
                if (event.data.isLast) this.isLastAnnounced = true;
            })),
            mergeMap((event: SocketEventI) => this.backend.getRequest(`common/spiceattachments/mobileupload/${this.token}/${event.data.fileId}`)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: (file: MobileUploadFileI) => this.zone.run(() => this.handOver(file)),
            error: () => this.close()
        });
    }

    /**
     * leaves the socket room and closes the token
     */
    public ngOnDestroy(): void {
        if (!this.token) return;

        this.socket.leaveRoom(SOCKET_NAMESPACE, this.token);
        this.backend.deleteRequest(`common/spiceattachments/mobileupload/${this.token}`).subscribe();
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * shows the QR code of the token and joins its socket room
     * @param upload
     */
    private startWaiting(upload: SpiceAttachmentMobileUploadI): void {
        this.token = upload.token;
        this.url.set(upload.url);
        this.socket.joinRoom(SOCKET_NAMESPACE, upload.token);
    }

    /**
     * hands a fetched file back, closing the modal once the last file the device sends or all files it takes arrived
     * @param file
     */
    private handOver(file: MobileUploadFileI): void {
        this.pendingCount.update(count => Math.max(0, count - 1));
        this.receivedFiles.update(files => [...files, file.filename]);
        this.response.emit(file);

        const isDone = (this.isLastAnnounced && this.pendingCount() == 0) || this.receivedFiles().length >= this.maxFiles();
        if (isDone) this.close();
    }
}
