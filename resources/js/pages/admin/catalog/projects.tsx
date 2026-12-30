import { Head, router, useForm } from '@inertiajs/react';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useListFilters } from '@/components/admin/ui';
import {
    CardCover,
    CardGrid,
    CatalogCard,
} from '@/components/admin/catalog/card';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import {
    ChecksField,
    firstError,
    NamesField,
    RowInput,
    RowsField,
    TextAreaField,
    TextField,
    useDrawer,
    WebsiteButton,
} from '@/components/admin/catalog/fields';
import {
    ArchivedWindow,
    CAN_RESTORE,
    FilterSelect,
    ListToolbar,
    useAsk,
    useRestore,
    ViewFacts,
} from '@/components/admin/catalog/list-parts';
import { catalogCrumbs } from '@/components/admin/catalog/nav';
import {
    noPhotos,
    photoError,
    photoFields,
    PhotosField,
    savedPhotos,
} from '@/components/staff/inventory-photos';
import type { PickedPhotos } from '@/components/staff/inventory-photos';
import { Badge, PageHead, StaffButton } from '@/components/staff/ui';
import { projects as projectsPage } from '@/routes/admin/catalog';
import {
    archive,
    store,
    switchMethod,
    update,
} from '@/routes/admin/catalog/projects';
import type { Option, ProjectCard, ProjectValues } from '@/types/catalog';

type Props = {
    filters: { q: string; status: string | null };
    projects: ProjectCard[];
    choices: { products: Option[]; categories: Option[] };
};

/** The website's finished projects, called Showcases in Regray, a card each. */
export default function Projects({ filters, projects, choices }: Props) {
    const { search, find, apply } = useListFilters(projectsPage().url, filters);
    const drawer = useDrawer<ProjectCard>();
    const { ask, dialog } = useAsk();
    const restoring = useRestore();
    const isArchive = filters.status === 'archived';
    const open = drawer.state;

    /** Asks before a project goes on the website or off it. */
    const askTurn = (
        project: ProjectCard,
        on: boolean,
        onSuccess: () => void,
    ) =>
        ask({
            title: on
                ? `Publish ${project.name}?`
                : `Take ${project.name} off the website?`,
            description: on
                ? 'It shows on the website, and on the pages of the stones it used.'
                : 'Visitors no longer see it. You can publish it again at any time.',
            confirm: on ? 'Publish project' : 'Take it off',
            tone: 'solid',
            onConfirm: () =>
                router.patch(
                    switchMethod(project.id).url,
                    { on },
                    { preserveScroll: true, preserveState: true, onSuccess },
                ),
        });
    const askArchive = (project: ProjectCard) =>
        ask({
            title: `Archive ${project.name}?`,
            description: `It leaves this page${project.published ? ' and the website' : ''}. ${CAN_RESTORE}`,
            confirm: 'Archive project',
            onConfirm: () =>
                router.delete(archive(project.id).url, {
                    preserveScroll: true,
                }),
        });
    const askRestore = (project: ProjectCard) =>
        restoring.ask(
            project,
            'project',
            'It returns to this page, not published. Publish it when it is ready.',
        );

    return (
        <>
            <Head title="Projects" />
            <PageHead
                title="Projects"
                keepAction
                action={
                    !isArchive && (
                        <StaffButton onClick={drawer.add}>
                            <Plus aria-hidden={true} className="size-4" />
                            Add project
                        </StaffButton>
                    )
                }
            >
                Past work shown on the website, newest first.
            </PageHead>

            <div className="flex flex-col gap-4 max-lg:mt-5 lg:-mt-2">
                <ListToolbar
                    id="project-search"
                    label="Search by name"
                    search={search}
                    onSearch={find}
                >
                    <FilterSelect
                        id="project-status"
                        label="Status"
                        all="All statuses"
                        value={filters.status}
                        options={[
                            { value: 'published', label: 'Published' },
                            { value: 'draft', label: 'Not published' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                <CardGrid
                    empty={
                        projects.length > 0
                            ? null
                            : isArchive && !filters.q
                              ? 'No archived projects.'
                              : filters.q || filters.status
                                ? 'No project matches. Try another name.'
                                : 'No projects yet. Add the first one.'
                    }
                >
                    {projects.map((project) => (
                        <CatalogCard
                            key={project.id}
                            name={project.name}
                            text={
                                project.archived
                                    ? `Archived by ${project.archived_by ?? 'someone'}`
                                    : `${project.values.location}, ${project.values.completed_year}`
                            }
                            cover={<CardCover image={project.cover} />}
                            status={<ProjectStatus project={project} />}
                            note={project.archived ?? project.categories}
                            isArchived={project.archived !== null}
                            onView={() => drawer.view(project)}
                            onEdit={() => drawer.edit(project)}
                            onArchive={() => askArchive(project)}
                            onRestore={() => askRestore(project)}
                        />
                    ))}
                </CardGrid>
            </div>

            {open?.mode === 'view' && open.item && !open.item.archived && (
                <CatalogDrawer
                    open
                    mode="view"
                    title={open.item.name}
                    description={open.item.values.location}
                    processing={false}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                    onSubmit={drawer.close}
                >
                    <div className="flex flex-col items-start gap-5">
                        <div className="w-full overflow-hidden rounded-md">
                            <CardCover image={open.item.cover} />
                        </div>
                        <ProjectStatus project={open.item} />
                        <p className="text-sm leading-relaxed whitespace-pre-line">
                            {open.item.values.overview}
                        </p>
                    </div>
                    <ViewFacts
                        items={[
                            ['Year completed', open.item.values.completed_year],
                            ['Categories', open.item.categories || 'None'],
                            ['Products used', open.item.products || 'None'],
                        ]}
                    />
                </CatalogDrawer>
            )}
            <ArchivedWindow
                item={open?.item?.archived ? open.item : null}
                onClose={drawer.close}
                onRestore={() => {
                    drawer.close();

                    if (open?.item) {
                        askRestore(open.item);
                    }
                }}
            />
            {open && open.mode !== 'view' && (
                <ProjectWindow
                    key={open.item?.id ?? 'new'}
                    project={open.item}
                    choices={choices}
                    onClose={drawer.close}
                    onTurn={askTurn}
                />
            )}
            {dialog}
            {restoring.dialog}
        </>
    );
}

function ProjectStatus({ project }: { project: ProjectCard }) {
    return project.archived ? (
        <Badge label="Archived" tone="slate" />
    ) : (
        <Badge
            label={project.published ? 'Published' : 'Not published'}
            tone={project.published ? 'green' : 'slate'}
        />
    );
}

const empty: ProjectValues = {
    name: '',
    location: '',
    completed_year: String(new Date().getFullYear()),
    overview: '',
    products: [],
    categories: [],
};

type Form = ProjectValues & {
    photos: PickedPhotos;
    new_categories: string[];
};

/** The window that adds or changes a project. */
function ProjectWindow({
    project,
    choices,
    onClose,
    onTurn,
}: {
    project: ProjectCard | null;
    choices: Props['choices'];
    onClose: () => void;
    onTurn: (project: ProjectCard, on: boolean, onSuccess: () => void) => void;
}) {
    const [isPublished, setIsPublished] = useState(project?.published ?? false);
    const form = useForm<Form>({
        ...(project?.values ?? empty),
        photos: project ? savedPhotos(project.photos) : noPhotos,
        new_categories: [],
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <CatalogDrawer
            open
            wide
            mode={project === null ? 'add' : 'edit'}
            title={project === null ? 'Add project' : `Edit ${project.name}`}
            confirm={project === null ? 'Add project' : 'Save project'}
            processing={form.processing}
            onClose={onClose}
            onSubmit={() => {
                form.transform(({ photos, ...current }) => ({
                    ...current,
                    ...photoFields(photos),
                }));
                form.submit(project === null ? store() : update(project.id), {
                    preserveScroll: true,
                    onSuccess: unlessBlocked(onClose),
                });
            }}
        >
            <div className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                <div className="flex min-w-0 flex-col gap-5">
                    <TextField
                        id="project-name"
                        label="Name"
                        value={form.data.name}
                        onChange={(name) => form.setData('name', name)}
                        error={errors.name}
                        required
                        max={150}
                    />
                    <TextField
                        id="project-location"
                        label="Location"
                        value={form.data.location}
                        onChange={(location) =>
                            form.setData('location', location)
                        }
                        error={errors.location}
                        required
                        max={255}
                    />
                    <TextField
                        id="project-year"
                        type="number"
                        label="Year completed"
                        value={form.data.completed_year}
                        onChange={(year) =>
                            form.setData('completed_year', year)
                        }
                        error={errors.completed_year}
                        required
                    />
                    <TextAreaField
                        id="project-overview"
                        label="Overview"
                        value={form.data.overview}
                        onChange={(overview) =>
                            form.setData('overview', overview)
                        }
                        error={errors.overview}
                        required
                        max={10000}
                    />
                </div>
                <div className="flex min-w-0 flex-col gap-5">
                    <PhotosField
                        value={form.data.photos}
                        onChange={(photos) => form.setData('photos', photos)}
                        // The same as ProjectCatalog::MOST_PHOTOS.
                        max={31}
                        main="cover"
                        stacked
                        error={photoError(errors)}
                    />
                    <ChecksField
                        label="Categories"
                        options={choices.categories}
                        value={form.data.categories}
                        onChange={(categories) =>
                            form.setData('categories', categories)
                        }
                        error={firstError(errors, 'categories')}
                    />
                    <RowsField
                        rows={form.data.new_categories}
                        onChange={(names) =>
                            form.setData('new_categories', names)
                        }
                        blank={() => ''}
                        addLabel="Add a category"
                        max={5}
                        render={(name, change, index) => (
                            <RowInput
                                label="Category name"
                                value={name}
                                max={100}
                                onChange={change}
                                error={errors[`new_categories.${index}`]}
                            />
                        )}
                    />
                </div>
            </div>
            <NamesField
                id="project-products"
                label="Products used"
                options={choices.products}
                value={form.data.products}
                onChange={(products) => form.setData('products', products)}
                error={firstError(errors, 'products')}
                hint="Type a name to add one."
            />
            {project && (
                <WebsiteButton
                    label={isPublished ? 'Take off the website' : 'Publish'}
                    text={
                        isPublished
                            ? 'Visitors see it now.'
                            : 'Visitors do not see it yet.'
                    }
                    onClick={() =>
                        onTurn(project, !isPublished, () =>
                            setIsPublished(!isPublished),
                        )
                    }
                />
            )}
        </CatalogDrawer>
    );
}

Projects.layout = {
    breadcrumbs: catalogCrumbs('Projects', projectsPage().url),
};
