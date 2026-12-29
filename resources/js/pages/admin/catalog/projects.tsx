import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useListFilters } from '@/components/admin/ui';
import { CardGrid, CatalogCard } from '@/components/admin/catalog/card';
import {
    CatalogDrawer,
    DrawerSection,
} from '@/components/admin/catalog/drawer';
import type { DrawerMode } from '@/components/admin/catalog/drawer';
import {
    GalleryField,
    ImageField,
    PickField,
    RowInput,
    RowsField,
    SlugField,
    SwitchField,
    TextAreaField,
    TextField,
    useDrawer,
} from '@/components/admin/catalog/fields';
import {
    FilterSelect,
    ListToolbar,
    RowActions,
    RowSwitch,
    useArchive,
} from '@/components/admin/catalog/list-parts';
import { CatalogHead, catalogCrumbs } from '@/components/admin/catalog/nav';
import { Badge, StaffButton } from '@/components/staff/ui';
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
    const archiving = useArchive();

    return (
        <>
            <Head title="Finished projects" />
            <CatalogHead
                title="Finished projects"
                section="projects"
                action={
                    <StaffButton onClick={drawer.add}>
                        <Plus aria-hidden={true} className="size-4" />
                        Add project
                    </StaffButton>
                }
            >
                The finished projects on the website, with their photos,
                categories and the products used.
            </CatalogHead>

            <div className="flex flex-col gap-4">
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
                        ]}
                        onChange={(status) => apply({ status })}
                    />
                </ListToolbar>

                <CardGrid
                    empty={
                        projects.length > 0
                            ? null
                            : filters.q || filters.status
                              ? 'No project matches. Try another name.'
                              : 'No finished projects yet. Add the first one.'
                    }
                >
                    {projects.map((project) => (
                        <CatalogCard
                            key={project.id}
                            image={project.cover}
                            title={project.name}
                            lines={[project.place, project.categories].filter(
                                Boolean,
                            )}
                            badge={
                                <Badge
                                    label={
                                        project.published
                                            ? 'Published'
                                            : 'Hidden'
                                    }
                                    tone={project.published ? 'green' : 'slate'}
                                />
                            }
                            toggle={
                                <RowSwitch
                                    name={project.name}
                                    on={project.published}
                                    route={switchMethod(project.id)}
                                />
                            }
                            actions={
                                <RowActions
                                    name={project.name}
                                    onView={() => drawer.view(project)}
                                    onEdit={() => drawer.edit(project)}
                                    onArchive={() =>
                                        archiving.ask(
                                            project.name,
                                            archive(project.id),
                                        )
                                    }
                                />
                            }
                        />
                    ))}
                </CardGrid>
            </div>

            {drawer.state && (
                <ProjectDrawer
                    key={drawer.state.item?.id ?? 'new'}
                    mode={drawer.state.mode}
                    project={drawer.state.item}
                    choices={choices}
                    onClose={drawer.close}
                    onEdit={drawer.toEdit}
                />
            )}
            {archiving.dialog}
        </>
    );
}

const empty: ProjectValues = {
    name: '',
    location: '',
    completed_year: String(new Date().getFullYear()),
    overview: '',
    products: [],
    categories: [],
    is_published: false,
};

type Form = ProjectValues & {
    cover: File | null;
    gallery: number[];
    new_gallery: File[];
    new_categories: string[];
};

function ProjectDrawer({
    mode,
    project,
    choices,
    onClose,
    onEdit,
}: {
    mode: DrawerMode;
    project: ProjectCard | null;
    choices: Props['choices'];
    onClose: () => void;
    onEdit: () => void;
}) {
    const form = useForm<Form>({
        ...(project?.values ?? empty),
        cover: null,
        gallery: project?.gallery.map((image) => image.id) ?? [],
        new_gallery: [],
        new_categories: [],
    });
    const errors = form.errors as Partial<Record<string, string>>;

    return (
        <CatalogDrawer
            open
            mode={mode}
            title={project === null ? 'Add a finished project' : project.name}
            processing={form.processing}
            onClose={onClose}
            onEdit={onEdit}
            onSubmit={() =>
                form.submit(project === null ? store() : update(project.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <DrawerSection title="Identity">
                <TextField
                    id="project-name"
                    label="Name"
                    value={form.data.name}
                    onChange={(name) => form.setData('name', name)}
                    error={errors.name}
                    required
                    max={150}
                />
                <SlugField slug={project?.slug ?? null} />
                <TextField
                    id="project-location"
                    label="Location"
                    value={form.data.location}
                    onChange={(location) => form.setData('location', location)}
                    error={errors.location}
                    required
                    max={255}
                />
                <TextField
                    id="project-year"
                    type="number"
                    label="Year completed"
                    value={form.data.completed_year}
                    onChange={(year) => form.setData('completed_year', year)}
                    error={errors.completed_year}
                    required
                />
            </DrawerSection>

            <DrawerSection title="Images">
                <ImageField
                    label="Cover"
                    current={project?.cover ?? null}
                    file={form.data.cover}
                    onChange={(file) => form.setData('cover', file)}
                    error={errors.cover}
                />
                <GalleryField
                    label="Gallery"
                    saved={project?.gallery ?? []}
                    keep={form.data.gallery}
                    onKeep={(keep) => form.setData('gallery', keep)}
                    files={form.data.new_gallery}
                    onFiles={(files) => form.setData('new_gallery', files)}
                    max={30}
                    error={
                        errors.gallery ??
                        errors.new_gallery ??
                        Object.entries(errors).find(([key]) =>
                            key.startsWith('new_gallery.'),
                        )?.[1]
                    }
                />
            </DrawerSection>

            <DrawerSection title="Overview">
                <TextAreaField
                    id="project-overview"
                    label="Overview"
                    value={form.data.overview}
                    onChange={(overview) => form.setData('overview', overview)}
                    error={errors.overview}
                    required
                    max={10000}
                />
            </DrawerSection>

            <DrawerSection title="Products used">
                <PickField
                    id="project-products"
                    label="Products used"
                    options={choices.products}
                    value={form.data.products}
                    onChange={(products) => form.setData('products', products)}
                    error={
                        errors.products ??
                        Object.entries(errors).find(([key]) =>
                            key.startsWith('products.'),
                        )?.[1]
                    }
                    addLabel="Add a product"
                />
            </DrawerSection>

            <DrawerSection title="Categories">
                <PickField
                    id="project-categories"
                    label="Categories"
                    options={choices.categories}
                    value={form.data.categories}
                    onChange={(categories) =>
                        form.setData('categories', categories)
                    }
                    error={errors.categories}
                    addLabel="Add a category"
                />
                <RowsField
                    label="New categories"
                    rows={form.data.new_categories}
                    onChange={(names) => form.setData('new_categories', names)}
                    blank={() => ''}
                    addLabel="Add a new category"
                    max={5}
                    hint="For a category the list does not have yet."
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
            </DrawerSection>

            <DrawerSection title="Display">
                <SwitchField
                    id="project-published"
                    label="Published"
                    hint="Shown on the website, its Blogs and the pages of the products used."
                    checked={form.data.is_published}
                    onChange={(on) => form.setData('is_published', on)}
                    error={errors.is_published}
                />
            </DrawerSection>
        </CatalogDrawer>
    );
}

Projects.layout = {
    breadcrumbs: catalogCrumbs('Finished projects', projectsPage().url),
};
