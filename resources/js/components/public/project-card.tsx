import { Link } from '@inertiajs/react';
import type { ProjectCard as Project } from '@/types/public';

/** A finished project: its cover, name, location and year. */
export function ProjectCard({ project }: { project: Project }) {
    return (
        <Link href={project.url} className="group flex flex-col gap-3">
            <div className="aspect-4/3 overflow-hidden rounded-md bg-muted">
                <img
                    alt=""
                    loading="lazy"
                    className="size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.02] motion-reduce:transition-none"
                    src={project.cover}
                />
            </div>
            <span className="flex flex-col gap-1 border-t border-border pt-3 text-left">
                <span className="text-[1.0625rem] font-medium">
                    {project.name}
                </span>
                <span className="text-sm text-muted-foreground">
                    {project.location} · {project.year}
                </span>
            </span>
        </Link>
    );
}
