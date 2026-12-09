@extends('admin.layouts.app')

@section('title', 'Edit Booking')

@section('content')
    <div class="content-area">

        <!-- ===== PAGE HEADER ===== -->
        <div class="eb-header">
            <div>
                <h2 class="eb-title">Edit Booking</h2>
                <p class="eb-subtitle">Update booking and payment status</p>
            </div>
            <a href="{{ route('admin.bookings.all') }}" class="eb-back-btn">
                <i class="bi bi-arrow-left"></i> Back to list
            </a>
        </div>

        <div class="eb-content">
            <form method="POST" action="{{ route('admin.bookings.update', ['type' => $bookingType, 'id' => $booking->id]) }}">
                @csrf
                @method('PUT')

                <!-- ===== BOOKING SUMMARY ===== -->
                <div class="eb-card">
                    <h5 class="eb-card-title">Booking Summary</h5>
                    <div class="eb-summary-grid">
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Booking ID</div>
                            <div class="eb-summary-value">#{{ $booking->booking_code_ref }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Booking Type</div>
                            <div class="eb-summary-value">{{ ucfirst($bookingType) }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Amount</div>
                            <div class="eb-summary-value">{{ $booking->formatted_amount }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Customer Name</div>
                            <div class="eb-summary-value">{{ $booking->customer_name }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Customer Email</div>
                            <div class="eb-summary-value">{{ $booking->customer_email }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Created Date</div>
                            <div class="eb-summary-value">{{ $booking->created_at->format('M j, Y g:i A') }}</div>
                        </div>
                    </div>
                </div>

                <!-- ===== UPDATE STATUS ===== -->
                <div class="eb-card">
                    <h5 class="eb-card-title">Update Status</h5>

                    <div class="eb-form-grid">
                        <div class="eb-field">
                            <label for="booking_status">Booking Status <span class="eb-required">*</span></label>
                            <select name="booking_status" id="booking_status" class="form-select @error('booking_status') is-invalid @enderror" required>
                                <option value="">Select status</option>
                                <option value="pending" {{ $booking->booking_status_flag === 'pending' ? 'selected' : '' }}>Pending</option>
                                <option value="confirmed" {{ $booking->booking_status_flag === 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                                <option value="cancelled" {{ $booking->booking_status_flag === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                            </select>
                            @error('booking_status')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="eb-field">
                            <label for="payment_status">Payment Status <span class="eb-required">*</span></label>
                            <select name="payment_status" id="payment_status" class="form-select @error('payment_status') is-invalid @enderror" required>
                                <option value="">Select payment status</option>
                                <option value="unpaid" {{ $booking->booking_payment_state === 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                                <option value="paid" {{ $booking->booking_payment_state === 'paid' ? 'selected' : '' }}>Paid</option>
                                <option value="refunded" {{ $booking->booking_payment_state === 'refunded' ? 'selected' : '' }}>Refunded</option>
                            </select>
                            @error('payment_status')
                            <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <!-- Current Status -->
                    <div class="eb-status-row">
                        <div class="eb-status-block">
                            <span class="eb-status-label">Current Booking Status</span>
                            <span class="badge-status {{ $booking->status_badge_class }}">
                                {{ ucfirst($booking->booking_status_flag) }}
                            </span>
                        </div>
                        <div class="eb-status-block">
                            <span class="eb-status-label">Current Payment Status</span>
                            <span class="badge-status {{ $booking->payment_status_badge_class }}">
                                {{ ucfirst($booking->booking_payment_state) }}
                            </span>
                        </div>
                    </div>
                </div>

                @if($bookingType === 'flight')
                @php
                    $fGuests = $booking->booking_guest;
                    while (is_string($fGuests)) { $fGuests = json_decode($fGuests, true); }
                    $fGuests = array_values(is_array($fGuests) ? $fGuests : []);
                    $fTickets = collect($booking->booking_ticket_numbers ?? []);
                    $fByName = $fTickets->keyBy(fn ($t) => strtoupper(preg_replace('/\s+/', ' ', trim((string) ($t['name'] ?? '')))));
                    $fName = fn ($g) => trim(($g['first_name'] ?? '') . ' ' . ($g['last_name'] ?? ''));
                    $fTicketFor = fn ($g, $i) => $fByName[strtoupper(preg_replace('/\s+/', ' ', $fName($g)))]['ticket'] ?? ($fTickets[$i]['ticket'] ?? '');
                    $fAqc = \App\Models\FlightBooking::supportsReserve($booking->booking_supplier_name);
                @endphp
                <!-- ===== FLIGHT RECORD (PNR / TICKETS) ===== -->
                <div class="eb-card">
                    <h5 class="eb-card-title">Flight Record
                        @if($booking->isReserved())<span class="badge-status status-pending ms-2">Reserved</span>@endif
                        @if($fTickets->isNotEmpty())<span class="badge-status status-confirmed ms-2">E-ticket Issued</span>@endif
                        @if($booking->isReservationCancelled())<span class="badge-status status-cancelled ms-2">Reservation Cancelled</span>@endif
                    </h5>
                    <div class="eb-summary-grid">
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Supplier</div>
                            <div class="eb-summary-value">{{ $booking->booking_supplier_name ?: 'N/A' }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Supplier Order ID</div>
                            <div class="eb-summary-value" style="word-break:break-all">{{ $booking->booking_order_id ?: '—' }}</div>
                        </div>
                        <div class="eb-summary-item">
                            <div class="eb-summary-label">Ticketed At</div>
                            <div class="eb-summary-value">{{ $booking->booking_ticketed_at ? \Carbon\Carbon::parse($booking->booking_ticketed_at)->format('M j, Y g:i A') : '—' }}</div>
                        </div>
                    </div>

                    <div class="eb-form-grid mt-3">
                        <div class="eb-field">
                            <label for="booking_air_pnr">PNR</label>
                            <input type="text" name="booking_air_pnr" id="booking_air_pnr" class="form-control @error('booking_air_pnr') is-invalid @enderror" value="{{ old('booking_air_pnr', $booking->booking_air_pnr) }}" maxlength="50" style="text-transform:uppercase">
                            @error('booking_air_pnr')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    @if(count($fGuests))
                        <div class="table-responsive mt-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>#</th><th>Traveller</th><th>Type</th><th>Ticket No.</th></tr></thead>
                                <tbody>
                                @foreach($fGuests as $i => $g)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>{{ $fName($g) ?: '—' }}</td>
                                        <td>{{ ucfirst($g['traveller_type'] ?? 'adults') }}</td>
                                        <td><input type="text" name="tickets[{{ $i }}]" class="form-control form-control-sm" value="{{ old('tickets.' . $i, $fTicketFor($g, $i)) }}" maxlength="40" placeholder="e.g. 157-1234567890"></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if(!empty($booking->booking_ticket_response))
                        <details class="mt-3">
                            <summary style="cursor:pointer">Ticket issuance response</summary>
                            <pre style="max-height:300px;overflow:auto;font-size:12px;background:#f8fafc;padding:10px;border-radius:8px">{{ json_encode($booking->booking_ticket_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                        </details>
                    @endif
                    @if($booking->canSupplierCancel())
                        <div class="mt-3 d-flex align-items-center gap-2 flex-wrap">
                            <button type="submit" form="aqcCancelForm" class="eb-btn eb-btn-outline" style="color:#B91C1C;border-color:#FCA5A5"
                                onclick="return confirm('Cancel booking PNR {{ $booking->booking_air_pnr }} with the airline? This cannot be undone.')">
                                <i class="bi bi-x-circle"></i> Cancel Booking
                            </button>
                            <small class="text-muted">Calls the {{ $booking->booking_supplier_name }} cancel API and marks this booking cancelled.</small>
                        </div>
                    @endif
                    @unless($fAqc)<small class="text-muted d-block mt-2">Reserve / Issue Ticket is only available for Amadeus Quick Connect bookings.</small>@endunless
                </div>
                @endif

                <!-- ===== ACTIONS ===== -->
                <div class="eb-actions">
                    <a href="{{ route('admin.bookings.all') }}" class="eb-btn eb-btn-outline">Cancel</a>
                    <button type="submit" class="eb-btn eb-btn-primary">
                        <i class="bi bi-check-circle"></i> Update Booking
                    </button>
                </div>
            </form>
            @if($bookingType === 'flight')
                <form method="POST" action="{{ route('admin.bookings.cancel-reservation', ['id' => $booking->id]) }}" id="aqcCancelForm">@csrf</form>
            @endif
        </div>
    </div>

@endsection
