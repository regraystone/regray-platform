import { Head, router } from '@inertiajs/react';
import {
    BackIcon,
    backLinkClass,
    ProjectStory,
} from '@/components/public/project-story';
import blogs from '@/routes/blogs';
import type { ProjectDetails } from '@/types/public';

export default function ProjectShow({ project }: { project: ProjectDetails }) {
    // "Return" goes back to wherever the visitor came from, or to the Blogs.
    const goBack = () => {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            router.visit(blogs.index());
        }
    };

    return (
        <>
            <Head title={project.name}>
                <meta
                    name="description"
                    content={project.excerpt.slice(0, 160)}
                />
            </Head>
            <div className="px-4 py-6 sm:px-8 lg:py-8">
                <div className="w-full">
                    <ProjectStory
                        project={project}
                        title={project.name}
                        storyHeading="Discover"
                        category={{
                            label: 'Categories',
                            value: project.categories.join(', '),
                        }}
                        back={
                            <button
                                type="button"
                                onClick={goBack}
                                className={`${backLinkClass} cursor-pointer`}
                            >
                                <BackIcon />
                                Return
                            </button>
                        }
                    />
                </div>
            </div>
        </>
    );
}
