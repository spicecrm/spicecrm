import {
  ChangeDetectorRef, Component, ComponentRef, Injector, OnInit, QueryList,
  ViewChildren,
  ChangeDetectionStrategy, inject
} from "@angular/core";
import {backend} from "../../services/backend.service";
import {AdminGroupI, AdminComponentI} from "../interfaces/systemui.interfaces";
import {toast} from "../../services/toast.service";
import {modal} from "../../services/modal.service";
import {CdkDragDrop, moveItemInArray} from "@angular/cdk/drag-drop";
import {forkJoin, Observable} from "rxjs";
import {map} from "rxjs/operators";
import {language} from "../../services/language.service";
import {AdminMenuManagerEditGroupModal} from "./adminmenumanagereditgroupmodal";
import {AdminMenuManagerEditComponentModal} from "./adminmenumanagereditcomponentmodal";
import {configurationService} from "../../services/configuration.service";


@Component({
    selector: 'admin-menu-manager',
    templateUrl: '../templates/adminmenumanager.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdminMenuManager implements OnInit { 
    public adminGroups: AdminGroupI[] = [];
    /**
     * the term the admin groups list is filtered by
     */
    public searchTerm: string = '';
    /**
     * true while the groups list renders a filtered subset instead of all groups
     */
    public isGroupFilterActive: boolean = false;
    /**
     * the lower case text the search term is matched against per admin group name: admin action, component name and label of all its admin components
     */
    public componentSearchTexts: Record<string, string> = {};
    /**
     * language service
     */
    private language = inject(language);
    public selectedAdminGroup: string;
    public adminComponents: AdminComponentI[] = [];
    /**
     * loading data
     */
    public isLoading: boolean = false;

    public editableAdminGroupScope: boolean;
    public filterComponents: string[] = [];
    public radioOptions = [
        {label: 'global', value: 'global'},
        {label: 'custom', value: 'custom'},
    ];
    public  selectedScope: string = 'global';
    public editMode: 'all' | 'custom' | 'none';


    constructor(private backend: backend,
                private modal: modal,
                private toast: toast,
                private cdRef: ChangeDetectorRef,
                public configurationService: configurationService,
                public injector: Injector) {
        this.editMode = this.configurationService.getCapabilityConfig('core').edit_mode;
    }
    public deleteAdminComponent(id: string) {
        this.modal.confirm('MSG_DELETE_RECORD', 'MSG_DELETE_RECORD').subscribe({
            next: (res) => {
                if (res) {
                    const adminComponent = this.adminComponents.find(r => r.id == id);

                    const table = adminComponent.scope == 'global' ? 'sysuiadmincomponents' : 'sysuicustomadmincomponents';

                    this.backend.deleteRequest(`configuration/configurator/${table}/${adminComponent.id}`).subscribe(() => {
                        this.toast.sendToast('MSG_SUCCESSFULLY_DELETED', 'success');
                        this.loadComponentSearchTexts();
                    });
                    this.adminComponents = this.adminComponents.filter(id => id.id != adminComponent.id);
                    this.adminComponents = [...this.adminComponents];
                    this.saveSequence('components');
                    this.cdRef.detectChanges();
                }
            }
        });
    }

    public editAdminComponent(id: string) {
        const adminComponent = this.adminComponents.find(ac => ac.id == id);
        this.openEditComponentModal(adminComponent);
    }

    private openEditComponentModal(component?:AdminComponentI){
        this.modal.openModal('AdminMenuManagerEditComponentModal').subscribe((modalRef: ComponentRef<AdminMenuManagerEditComponentModal>) => {
            const index = component ? this.adminComponents.indexOf(component) : -1;

            const newComponent: AdminComponentI = component
                ? {...component}
                : {
                    id: '',
                    admingroup: this.selectedAdminGroup,
                    adminaction: '',
                    admin_label: '',
                    component: '',
                    componentconfig: '',
                    icon: '',
                    version: '',
                    package: '',
                    scope: this.selectedScope,
                    scope_icon: '',
                    sequence: this.adminComponents.length
                };

            modalRef.instance.newComponent = newComponent;

            modalRef.instance.save$.subscribe({
                next: (savedComponent: AdminComponentI) => {
                    if(component) {
                        this.adminComponents.splice(index, 1, savedComponent);
                    } else {
                        this.adminComponents.push(savedComponent);
                    }
                    this.loadComponentSearchTexts();
                    this.cdRef.detectChanges();
                }
            })
        });
    }

    public addAdminComponent() {
        this.openEditComponentModal();
    }

    public ngOnInit(): void {
        this.loadAdminGroups();
        this.loadComponentSearchTexts();
    }

    public handleSelectedItemChange(groupName: string) {
        const selectedGroup = this.adminGroups.find(group => group.name === groupName);
        if (!selectedGroup) {
            this.toast.sendToast('Group not found!', 'error');
            return;
        }

        this.selectedAdminGroup = selectedGroup.name;
        this.editableAdminGroupScope = selectedGroup.scope === 'global';

        // Load the admin components for the selected group
        this.loadAdminComponents();
    }

    private loadAdminComponents() {
        this.isLoading = true;
        this.cdRef.detectChanges();

        this.loadAllAdminComponents().subscribe({
            next: (allComponents: AdminComponentI[]) => {
                this.isLoading = false;

                this.setComponentSearchTexts(allComponents);

                this.adminComponents = allComponents
                    .filter(component => component.admingroup === this.selectedAdminGroup)
                    .sort((a, b) => a.sequence - b.sequence);

                this.filterComponents = this.adminComponents.map(ac => ac.component);
            },
            error: () => {
                this.isLoading = false;
                this.toast.sendToast('Failed to load components!', 'error');
            }
        });
    }

    /**
     * loads the global and custom admin components of all groups, each marked with its scope
     */
    private loadAllAdminComponents(): Observable<AdminComponentI[]> {
        return forkJoin({
            globalComponents: this.backend.getRequest(`configuration/configurator/entries/sysuiadmincomponents`),
            customComponents: this.backend.getRequest(`configuration/configurator/entries/sysuicustomadmincomponents`)
        }).pipe(
            map(({globalComponents, customComponents}) => [
                ...(globalComponents || []).map((component: AdminComponentI) => ({...component, scope: 'global'})),
                ...(customComponents || []).map((component: AdminComponentI) => ({...component, scope: 'custom'}))
            ])
        );
    }

    /**
     * loads all admin components and rebuilds the search texts of the groups from them
     */
    private loadComponentSearchTexts(): void {
        this.loadAllAdminComponents().subscribe(components => {
            this.setComponentSearchTexts(components);
            this.cdRef.detectChanges();
        });
    }

    /**
     * builds the search text per admin group from the admin action, component name and label of its admin components
     * @param components
     */
    private setComponentSearchTexts(components: AdminComponentI[]): void {
        const searchTexts: Record<string, string> = {};
        for (const component of components) {
            const label: string = component.admin_label ? this.language.getLabel(component.admin_label) : '';
            const text: string = [component.adminaction, component.component, component.admin_label, label].join(' ').toLowerCase();
            searchTexts[component.admingroup] = `${searchTexts[component.admingroup] ?? ''} ${text}`;
        }
        this.componentSearchTexts = searchTexts;
    }

    public deleteAdminGroup(id: string) {
        this.modal.confirm('MSG_DELETE_RECORD', 'MSG_DELETE_RECORD').subscribe({
            next: (res) => {
                if (res) {
                    const adminGroup = this.adminGroups.find(r => r.id == id);

                    const groupTable = adminGroup.scope == 'global' ? 'sysuiadmingroups' : 'sysuicustomadmingroups';
                    const componentsTable = adminGroup.scope == 'global' ? 'sysuiadmincomponents' : 'sysuicustomadmincomponents';

                    const componentDeletionObservables = this.adminComponents
                        .filter(component => component.admingroup === adminGroup.name)
                        .map(component =>
                            this.backend.deleteRequest(`configuration/configurator/${componentsTable}/${component.id}`)
                        );

                    if (componentDeletionObservables.length > 0) {
                        forkJoin(componentDeletionObservables).subscribe({
                            next: () => {
                                this.adminComponents = this.adminComponents.filter(
                                    component => component.admingroup !== adminGroup.name
                                );

                                this.backend.deleteRequest(`configuration/configurator/${groupTable}/${adminGroup.id}`).subscribe(() => {
                                    this.toast.sendToast('MSG_SUCCESSFULLY_DELETED', 'success');
                                });

                                this.adminGroups = this.adminGroups.filter(group => group.id !== adminGroup.id);
                                this.adminGroups = [...this.adminGroups];
                                this.saveSequence('groups');
                                this.cdRef.detectChanges();
                            },
                            error: (err) => {
                                this.toast.sendToast('Failed to delete related components', 'error');
                                console.error('Error deleting components:', err);
                            }
                        });
                    } else {
                        this.backend.deleteRequest(`configuration/configurator/${groupTable}/${adminGroup.id}`).subscribe(() => {
                            this.toast.sendToast('MSG_SUCCESSFULLY_DELETED', 'success');
                            this.adminGroups = this.adminGroups.filter(group => group.id !== adminGroup.id);
                            this.adminGroups = [...this.adminGroups];
                            this.saveSequence('groups');
                            this.cdRef.detectChanges();
                        });
                    }
                }
            }
        });
    }

    public editAdminGroup(id: string) {
        const adminGroup = this.adminGroups.find(ag => ag.id == id);
        this.openEditGroupModal(adminGroup);
    }

    private openEditGroupModal(group?:AdminGroupI){
        this.modal.openModal('AdminMenuManagerEditGroupModal').subscribe((modalRef: ComponentRef<AdminMenuManagerEditGroupModal>) => {
            const index = group ? this.adminGroups.indexOf(group) : -1;
            const newGroup: AdminGroupI = group
            ? {...group}
                : {
                id: '',
                name: '',
                label: '',
                version: '',
                package: '',
                scope: this.selectedScope,
                scope_icon: '',
                sequence: this.adminGroups.length,
            };

            modalRef.instance.newGroup = newGroup;

            modalRef.instance.save$.subscribe({
                next: (newGroup: AdminGroupI) => {
                    if(group) {
                        this.adminGroups.splice(index, 1, newGroup);
                    }else {
                        this.adminGroups.push(newGroup);
                    }
                    this.cdRef.detectChanges();
                }
            })
        });
    }

    public addAdminGroup() {
        this.openEditGroupModal();
    }

    private loadAdminGroups() {
        this.isLoading = true;
        this.cdRef.detectChanges();

        const groupObservable = this.selectedScope === 'global'
            ? this.backend.getRequest('configuration/configurator/entries/sysuiadmingroups')
            : this.backend.getRequest('configuration/configurator/entries/sysuicustomadmingroups');

        groupObservable.subscribe({
            next: (groups) => {
                this.isLoading = false;

                const groupsWithScope = (groups || []).map(group => ({
                    ...group,
                    scope: this.selectedScope
                }));

                this.adminGroups = groupsWithScope.sort((a, b) => a.sequence - b.sequence);
            },
            error: (err) => {
                this.isLoading = false;
                console.error('Error loading admin groups:', err);
            }
        });
    }
    /**
     * set the search term and filter the admin groups list
     * @param searchTerm
     */
    public setSearchTerm(searchTerm: string) {
        this.searchTerm = searchTerm;
        this.isGroupFilterActive = !!searchTerm?.trim();
        this.cdRef.detectChanges();
    }

    public onScopeChange(scope: string) {
        this.selectedScope = scope;
        this.selectedAdminGroup = null;
        this.adminComponents = [];
        this.loadAdminGroups();
    }

    /**
     * reorder the dropped entry and save the new sequence, ignoring group drops while the groups list is filtered
     * @param event
     * @param type
     */
    public drop(event: CdkDragDrop<any[]>, type: 'components' | 'groups') {
        let dataArray: any[];

        if (type === 'components') {
            dataArray = this.adminComponents;
        } else {
            // the rendered list is a filtered subset, so its indexes do not map to the full array
            if (this.isGroupFilterActive) return;
            dataArray = this.adminGroups;
        }

        moveItemInArray(dataArray, event.previousIndex, event.currentIndex);

        this.saveSequence(type);
    }

    public saveSequence(type: 'components' | 'groups') {
        let dataArray: (AdminComponentI | AdminGroupI)[];
        let globalTable: string;
        let customTable: string;

        if (type === 'components') {
            dataArray = this.adminComponents;
            globalTable = 'sysuiadmincomponents';
            customTable = 'sysuicustomadmincomponents';
        } else {
            dataArray = this.adminGroups;
            globalTable = 'sysuiadmingroups';
            customTable = 'sysuicustomadmingroups';
        }

        dataArray.forEach((entry, index) => {
            entry.sequence = index;
        });

        const globalEntries = dataArray
            .filter(e => e.scope === 'global')
            .map(e => {
                const clonedEntry = {...e};
                delete clonedEntry.scope;
                return clonedEntry;
            });

        const customEntries = dataArray
            .filter(e => e.scope === 'custom')
            .map(e => {
                const clonedEntry = {...e};
                delete clonedEntry.scope;
                return clonedEntry;
            });

        if (globalEntries.length > 0) {
            this.backend.postRequest(`configuration/configurator/${globalTable}`, null, {config: globalEntries}).subscribe();
        }

        if (customEntries.length > 0) {
            this.backend.postRequest(`configuration/configurator/${customTable}`, null, {config: customEntries}).subscribe();
        }
    }
}