<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Ban, ChevronDown, HandCoins, ShoppingBasket } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { voidCharge } from '@/actions/App/Http/Controllers/EmployeePayrollChargeController';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

export type PayrollCharge = {
    public_uuid: string;
    business_date: string;
    occurred_at: string;
    category: 'ProductPurchase' | 'Loan';
    amount: number;
    description: string | null;
    status: 'Active' | 'Voided';
    voided_at: string | null;
    void_reason: string | null;
    voided_by: { id: number; name: string } | null;
};

const props = defineProps<{
    employeeId: number;
    charges: PayrollCharge[];
}>();

const { t, locale } = useI18n();
const isOpen = ref(false);
const chargeToVoid = ref<PayrollCharge | null>(null);
const voidForm = useForm({ reason: '' });

function formatCurrency(value: number): string {
    return new Intl.NumberFormat(locale.value, {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(value);
}

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return new Intl.DateTimeFormat(locale.value, {
        day: 'numeric',
        month: 'short',
    }).format(new Date(year, month - 1, day));
}

function openVoidDialog(charge: PayrollCharge): void {
    voidForm.reset();
    voidForm.clearErrors();
    chargeToVoid.value = charge;
}

function closeVoidDialog(): void {
    if (voidForm.processing) return;
    chargeToVoid.value = null;
    voidForm.reset();
    voidForm.clearErrors();
}

function submitVoid(): void {
    if (!chargeToVoid.value) return;

    voidForm.patch(
        voidCharge({
            employee: props.employeeId,
            payrollCharge: chargeToVoid.value.public_uuid,
        }).url,
        {
            preserveScroll: true,
            onSuccess: closeVoidDialog,
        },
    );
}
</script>

<template>
    <Card v-if="charges.length > 0" class="overflow-hidden">
        <Collapsible v-model:open="isOpen">
            <CardHeader
                class="gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="space-y-1.5">
                    <CardTitle>{{
                        t('reports.payroll_charges.title')
                    }}</CardTitle>
                    <CardDescription>
                        {{ t('reports.payroll_charges.description') }}
                    </CardDescription>
                </div>
                <CollapsibleTrigger as-child>
                    <Button
                        variant="outline"
                        size="sm"
                        class="w-full gap-2 sm:w-auto"
                    >
                        {{
                            isOpen
                                ? t('reports.payroll_charges.hide')
                                : t('reports.payroll_charges.show', {
                                      count: charges.length,
                                  })
                        }}
                        <ChevronDown
                            class="size-4 transition-transform"
                            :class="{ 'rotate-180': isOpen }"
                        />
                    </Button>
                </CollapsibleTrigger>
            </CardHeader>

            <CollapsibleContent>
                <CardContent class="grid gap-3 pt-0 md:grid-cols-2">
                    <article
                        v-for="charge in charges"
                        :key="charge.public_uuid"
                        class="relative overflow-hidden rounded-xl border bg-muted/20 p-4"
                        :class="{
                            'opacity-60': charge.status === 'Voided',
                        }"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                <div
                                    class="grid size-10 shrink-0 place-items-center rounded-full"
                                    :class="
                                        charge.category === 'ProductPurchase'
                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'
                                            : 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300'
                                    "
                                >
                                    <ShoppingBasket
                                        v-if="
                                            charge.category ===
                                            'ProductPurchase'
                                        "
                                        class="size-5"
                                    />
                                    <HandCoins v-else class="size-5" />
                                </div>
                                <div class="min-w-0">
                                    <p
                                        class="font-semibold"
                                        :class="{
                                            'line-through':
                                                charge.status === 'Voided',
                                        }"
                                    >
                                        {{
                                            t(
                                                charge.category ===
                                                    'ProductPurchase'
                                                    ? 'reports.payroll_charges.product'
                                                    : 'reports.payroll_charges.loan',
                                            )
                                        }}
                                    </p>
                                    <p
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ formatDate(charge.business_date) }}
                                    </p>
                                </div>
                            </div>
                            <Badge
                                :variant="
                                    charge.status === 'Active'
                                        ? 'secondary'
                                        : 'outline'
                                "
                            >
                                {{
                                    t(
                                        charge.status === 'Active'
                                            ? 'reports.payroll_charges.active'
                                            : 'reports.payroll_charges.voided',
                                    )
                                }}
                            </Badge>
                        </div>

                        <div class="mt-4 flex items-end justify-between gap-4">
                            <p class="min-w-0 text-sm text-muted-foreground">
                                {{
                                    charge.description ||
                                    t('reports.payroll_charges.no_description')
                                }}
                            </p>
                            <p
                                class="shrink-0 text-lg font-bold text-red-600 tabular-nums"
                                :class="{
                                    'line-through': charge.status === 'Voided',
                                }"
                            >
                                -{{ formatCurrency(charge.amount) }}
                            </p>
                        </div>

                        <div
                            v-if="charge.status === 'Voided'"
                            class="mt-3 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                        >
                            {{ t('reports.payroll_charges.void_reason') }}:
                            {{ charge.void_reason }}
                            <span v-if="charge.voided_by">
                                · {{ charge.voided_by.name }}
                            </span>
                        </div>

                        <Button
                            v-else
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="mt-3 min-h-10 gap-2 text-red-600 hover:text-red-700"
                            @click="openVoidDialog(charge)"
                        >
                            <Ban class="size-4" />
                            {{ t('reports.payroll_charges.void_action') }}
                        </Button>
                    </article>
                </CardContent>
            </CollapsibleContent>
        </Collapsible>

        <Dialog
            :open="chargeToVoid !== null"
            @update:open="(open) => !open && closeVoidDialog()"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        t('reports.payroll_charges.void_title')
                    }}</DialogTitle>
                    <DialogDescription>
                        {{ t('reports.payroll_charges.void_description') }}
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submitVoid">
                    <div class="grid gap-2">
                        <Label for="payroll_charge_void_reason">
                            {{ t('reports.payroll_charges.reason') }}
                        </Label>
                        <textarea
                            id="payroll_charge_void_reason"
                            v-model="voidForm.reason"
                            maxlength="255"
                            rows="3"
                            class="min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <InputError :message="voidForm.errors.reason" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="closeVoidDialog"
                        >
                            {{ t('common.cancel') }}
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="
                                voidForm.processing || !voidForm.reason.trim()
                            "
                        >
                            {{ t('reports.payroll_charges.confirm_void') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </Card>
</template>
