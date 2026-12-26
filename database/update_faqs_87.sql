-- =====================================================================
-- JCC.LK - Complete Official 87 FAQs (13 Categories)
-- Replaces sample FAQs with the full official Jayathissa Lanka Express FAQ
-- =====================================================================
USE `jcc_enterprise_db`;
SET NAMES utf8mb4;

TRUNCATE TABLE `faqs`;

INSERT INTO `faqs` (`category`, `question`, `answer`, `sort_order`, `is_active`) VALUES
-- 1. ABOUT JAYATHISSA LANKA (1-5)
('1. About Jayathissa Lanka', '1. What is Jayathissa Lanka Enterprises (Pvt) Ltd.?', 'Jayathissa Lanka Enterprises (Pvt) Ltd. is a Sri Lankan business organisation operating across multiple business sectors, providing products, services and solutions to customers.', 1, 1),
('1. About Jayathissa Lanka', '2. What is JCC.LK?', 'JCC.LK is the company''s online business platform, providing access to company information, business services, online facilities and passenger transportation reservations.', 2, 1),
('1. About Jayathissa Lanka', '3. What is Jayathissa Lanka Express?', 'Jayathissa Lanka Express is the passenger transportation division of Jayathissa Lanka Enterprises (Pvt) Ltd., providing scheduled bus transportation and related transport services.', 3, 1),
('1. About Jayathissa Lanka', '4. Where is your company located?', '367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka.', 4, 1),
('1. About Jayathissa Lanka', '5. How can I contact Jayathissa Lanka?', 'For bus reservations, journey information, luggage enquiries and transport-related assistance, contact:\nBus Contact: 078 39 700 39\nYou can also visit www.jcc.lk.', 5, 1),

-- 2. ONLINE BUS RESERVATIONS (6-14)
('2. Online Bus Reservations', '6. How can I book a bus ticket online?', 'Visit https://www.jcc.lk/booking.php and follow these steps:\n• Select your departure location.\n• Select your destination.\n• Choose your travel date.\n• View available bus services.\n• Select your preferred vehicle.\n• Choose an available seat.\n• Enter passenger information.\n• Review your journey and ticket fare.\n• Complete the available payment process.\n• Receive your booking confirmation and electronic ticket.', 6, 1),
('2. Online Bus Reservations', '7. Can I select my preferred seat?', 'Yes. The online reservation system is designed to display the seating layout and available seats. You can select your preferred seat from the available options.', 7, 1),
('2. Online Bus Reservations', '8. Can I reserve more than one seat?', 'Yes. Multiple-seat reservations are subject to available seats and the booking system''s permitted passenger limits.', 8, 1),
('2. Online Bus Reservations', '9. Can I book a ticket for another person?', 'Yes. Enter the correct travelling passenger''s information when making the reservation.', 9, 1),
('2. Online Bus Reservations', '10. Can I book a ticket on the day of travel?', 'Same-day bookings may be available depending on seat availability, booking cut-off times and operational arrangements.', 10, 1),
('2. Online Bus Reservations', '11. Is my seat confirmed immediately after selecting it?', 'No. Selecting a seat does not necessarily confirm a reservation. Your seat is confirmed only after the booking system successfully completes the reservation process.', 11, 1),
('2. Online Bus Reservations', '12. Can I make a reservation without payment?', 'This depends on the payment and reservation options enabled for the selected service. An unpaid or pending reservation should not be considered confirmed unless the system explicitly confirms it.', 12, 1),
('2. Online Bus Reservations', '13. How can I check my booking details?', 'Use the My Bookings section on JCC.LK, where available, to retrieve your reservation details using the required booking information.', 13, 1),
('2. Online Bus Reservations', '14. What should I do if I enter incorrect passenger information?', 'Contact the company as soon as possible with your booking reference. Changes are subject to booking conditions and system capabilities.', 14, 1),

-- 3. BUS FLEET & VEHICLE INFORMATION (15-20)
('3. Bus Fleet & Vehicle Information', '15. What vehicles are available under Jayathissa Lanka Express?', 'The currently provided fleet information includes:\n• EP – NC 7431 | Lanka Ashok Leyland DS | 59 seats | Route: Nuwaragala – Siripura – Dehiattakandiya – Mahiyanganaya – Kandy | NTC Permit: A11307\n• EP – ND 3774 | Lanka Ashok Leyland DS | 54 seats | Route: Ihala Yakkure – Siripura – Dehiattakandiya – Mahiyanganaya\n• EP – HW 9897 | Lanka Ashok Leyland DS | 54 seats | Route: Ihala Yakkure – Siripura – Dehiattakandiya – Mahiyanganaya\n• EP – NF 1181 | Full Air-Conditioned Coach | 49 seats | Route: Subject to published service information and availability.', 15, 1),
('3. Bus Fleet & Vehicle Information', '16. How can I identify the bus I have booked?', 'Check the vehicle registration number displayed on your booking confirmation or e-ticket.', 16, 1),
('3. Bus Fleet & Vehicle Information', '17. Will the vehicle registration number appear on my ticket?', 'The electronic ticket should display the assigned vehicle registration number so passengers can identify their booked service.', 17, 1),
('3. Bus Fleet & Vehicle Information', '18. Can the assigned vehicle change?', 'In exceptional circumstances, vehicle assignments may change due to operational or maintenance requirements. Passengers should be informed of any material change affecting their booking.', 18, 1),
('3. Bus Fleet & Vehicle Information', '19. Are all vehicles air-conditioned?', 'Not all vehicles are air-conditioned. The applicable vehicle type and facilities should be checked before confirming your reservation.', 19, 1),
('3. Bus Fleet & Vehicle Information', '20. Can I see the bus photographs before booking?', 'Where available, vehicle photographs and seating-layout information can be displayed on the bus details page.', 20, 1),

-- 4. ROUTES & TIMETABLES (21-27)
('4. Routes & Timetables', '21. Which routes are operated by Jayathissa Lanka Express?', 'Published service information includes:\n• Nuwaragala – Siripura – Dehiattakandiya – Mahiyanganaya – Kandy.\n• Ihala Yakkure – Siripura – Dehiattakandiya – Mahiyanganaya.', 21, 1),
('4. Routes & Timetables', '22. How can I check bus departure times?', 'Visit the Routes & Schedules page on www.jcc.lk or use the online booking system to check available journey dates and departure times.', 22, 1),
('4. Routes & Timetables', '23. Are intermediate bus stops available?', 'Passengers may board and alight at eligible registered stops, subject to the route, applicable fare, service conditions and seat availability.', 23, 1),
('4. Routes & Timetables', '24. Can I get off before reaching the final destination?', 'Yes, subject to your booked destination, the vehicle''s authorised stopping locations and applicable transport conditions.', 24, 1),
('4. Routes & Timetables', '25. Are the displayed departure times guaranteed?', 'Published departure times are scheduled times. Actual journeys may be affected by road conditions, traffic, weather, emergencies and other operational circumstances.', 25, 1),
('4. Routes & Timetables', '26. How early should I arrive at the boarding point?', 'Passengers are advised to arrive at least 15 minutes before the scheduled departure time.', 26, 1),
('4. Routes & Timetables', '27. What happens if the bus is delayed?', 'Passengers should contact the bus service using 078 39 700 39 or check official service announcements for available updates.', 27, 1),

-- 5. BUS FARES & TICKET INFORMATION (28-33)
('5. Bus Fares & Ticket Information', '28. How can I check the ticket price?', 'Use the Bus Fares section or online booking system on JCC.LK. Select your boarding point and destination to check the applicable fare.', 28, 1),
('5. Bus Fares & Ticket Information', '29. Are fares calculated according to the distance travelled?', 'Fares are determined according to the applicable approved fare structure and the registered fare stages for the selected service.', 29, 1),
('5. Bus Fares & Ticket Information', '30. Can I book between two intermediate stops?', 'Yes, where the selected journey is permitted by the registered route and fare structure.', 30, 1),
('5. Bus Fares & Ticket Information', '31. Are ticket fares the same for every vehicle?', 'Not necessarily. Fares may differ depending on the applicable service, vehicle category, route and approved fare structure.', 31, 1),
('5. Bus Fares & Ticket Information', '32. Will I receive a ticket after booking?', 'Yes. Successfully confirmed online reservations should provide an electronic ticket containing the journey and passenger details.', 32, 1),
('5. Bus Fares & Ticket Information', '33. What information is displayed on a bus ticket?', 'A passenger ticket should contain:\n• Company and service identification.\n• Booking reference number.\n• Vehicle registration number.\n• Passenger name.\n• Journey date.\n• Boarding location.\n• Destination.\n• Scheduled departure time.\n• Seat number.\n• Applicable ticket fare.\n• Booking status.\n• Relevant booking terms.', 33, 1),

-- 6. LUGGAGE, BAGGAGE SPACE & LUGGAGE TICKETS (34-48)
('6. Luggage, Baggage Space & Luggage Tickets', '34. Can I carry luggage when travelling?', 'Yes. Passengers may carry luggage subject to the available luggage storage space, vehicle capacity and applicable transport conditions.', 34, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '35. Is luggage space available on the bus?', 'Luggage facilities depend on the vehicle design. Where available, luggage may be placed in the designated luggage compartment or other approved storage areas.', 35, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '36. Is there a separate luggage compartment?', 'Luggage storage arrangements vary by vehicle. Passengers should check the available luggage facilities of their selected vehicle before travelling.', 36, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '37. Is there a luggage weight or size limit?', 'Luggage acceptance is subject to vehicle capacity, safe storage requirements and the company''s applicable baggage policy. Any weight or size limits should be confirmed before travel.', 37, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '38. Do I need a separate luggage ticket?', 'Where a separate luggage charge or baggage registration system applies, an appropriate luggage ticket or receipt should be issued.', 38, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '39. What is a luggage ticket?', 'A luggage ticket is a document or receipt used to identify and record accepted baggage separately from the passenger''s travel ticket, where the baggage handling procedure requires it.', 39, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '40. Why should I keep my luggage ticket?', 'Keep your luggage ticket or baggage receipt until your luggage has been collected. It can help identify and verify your baggage when collecting it at the destination.', 40, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '41. Can I carry large bags, suitcases or travel boxes?', 'Large items are subject to available storage capacity, dimensions, safe handling and prior approval where required. Contact the bus service before travelling with oversized baggage.', 41, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '42. Can I carry fragile items?', 'Fragile items should be properly packed and declared where necessary. Acceptance depends on the applicable baggage conditions and available safe storage arrangements.', 42, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '43. Can I carry valuable items in the luggage compartment?', 'Passengers are advised to keep money, jewellery, important documents, electronic devices and other valuable belongings with them rather than placing them in checked or stored luggage.', 43, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '44. Can I carry food items and personal belongings?', 'Permitted personal belongings may be carried subject to hygiene, safety, storage and applicable transport conditions.', 44, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '45. What happens if my luggage is lost?', 'Immediately contact the company using 078 39 700 39. Provide your journey date, vehicle registration number, boarding and destination points, luggage description and any luggage ticket number.', 45, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '46. What happens if my luggage is damaged?', 'Report the issue as soon as possible and provide the relevant luggage ticket, photographs and other available evidence. The matter will be reviewed under the applicable baggage policy and legal requirements.', 46, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '47. Can I send a parcel through the bus?', 'Parcel or goods transportation is not automatically included in passenger luggage facilities. Acceptance, charges and documentation must be confirmed with the company before sending anything.', 47, 1),
('6. Luggage, Baggage Space & Luggage Tickets', '48. Can I travel with animals or pets?', 'Animal transportation is subject to applicable laws, safety requirements, vehicle arrangements and company approval. Contact the company before travelling with an animal.', 48, 1),

-- 7. PAYMENTS & ELECTRONIC TICKETS (49-54)
('7. Payments & Electronic Tickets', '49. Which payment methods are accepted?', 'The payment methods currently enabled by the online reservation system will be displayed during checkout.', 49, 1),
('7. Payments & Electronic Tickets', '50. Can I download my electronic ticket?', 'Yes. A confirmed online reservation should provide an option to download or print the electronic ticket.', 50, 1),
('7. Payments & Electronic Tickets', '51. Can I show my ticket on my mobile phone?', 'Passengers may present their electronic ticket on a mobile device where accepted by the service. Keep your booking reference accessible.', 51, 1),
('7. Payments & Electronic Tickets', '52. What should I do if money is deducted but I do not receive a ticket?', 'Do not immediately repeat the payment. Keep your transaction reference and payment evidence, then contact the company for verification.', 52, 1),
('7. Payments & Electronic Tickets', '53. Can I get a duplicate ticket?', 'Contact customer support with your booking reference and required verification details to request access to your booking confirmation again.', 53, 1),
('7. Payments & Electronic Tickets', '54. What is a booking reference number?', 'A booking reference is a unique identification number generated by the reservation system to identify your booking.', 54, 1),

-- 8. CANCELLATIONS, REFUNDS & BOOKING CHANGES (55-60)
('8. Cancellations, Refunds & Booking Changes', '55. Can I cancel my reservation?', 'Cancellations are subject to the published cancellation policy and applicable booking conditions.', 55, 1),
('8. Cancellations, Refunds & Booking Changes', '56. Can I change my travel date?', 'Date changes are subject to availability, booking status and the applicable modification policy.', 56, 1),
('8. Cancellations, Refunds & Booking Changes', '57. Can I change my selected seat?', 'Seat changes may be permitted subject to availability and the reservation system''s modification facilities.', 57, 1),
('8. Cancellations, Refunds & Booking Changes', '58. Will I receive a refund if I cancel?', 'Refund eligibility, deductions and processing periods are governed by the applicable refund and cancellation policy.', 58, 1),
('8. Cancellations, Refunds & Booking Changes', '59. What happens if a bus service is cancelled?', 'Passengers should receive appropriate information about the affected journey and the available arrangements under the company''s booking and refund policies.', 59, 1),
('8. Cancellations, Refunds & Booking Changes', '60. What should I do if I miss my scheduled bus?', 'Contact the company immediately. Any alternative arrangements, ticket changes or refunds are subject to the applicable conditions.', 60, 1),

-- 9. PASSENGER SAFETY & TRAVEL CONDITIONS (61-66)
('9. Passenger Safety & Travel Conditions', '61. Are passengers required to follow bus safety instructions?', 'Yes. Passengers must follow applicable road transport laws, vehicle safety requirements and reasonable instructions issued by authorised transport personnel.', 61, 1),
('9. Passenger Safety & Travel Conditions', '62. Can I travel while standing?', 'Passengers must comply with the permitted passenger capacity and applicable vehicle safety regulations. Standing is not permitted where prohibited by the vehicle''s operating conditions or applicable law.', 62, 1),
('9. Passenger Safety & Travel Conditions', '63. Can I smoke inside the bus?', 'Passengers must comply with applicable Sri Lankan laws and restrictions concerning smoking in public transport vehicles.', 63, 1),
('9. Passenger Safety & Travel Conditions', '64. Can I carry dangerous or prohibited goods?', 'Dangerous, hazardous, illegal or prohibited items must not be carried. All baggage is subject to applicable legal and safety requirements.', 64, 1),
('9. Passenger Safety & Travel Conditions', '65. What should I do if I leave something on the bus?', 'Contact 078 39 700 39 with your vehicle registration number, journey date, seat number and a description of the lost property.', 65, 1),
('9. Passenger Safety & Travel Conditions', '66. Can children travel on the bus?', 'Children may travel subject to applicable passenger regulations, safety requirements and the company''s booking conditions. Confirm any child-seat or separate-seat requirements before booking.', 66, 1),

-- 10. PRIVATE BUS HIRE & SPECIAL TRANSPORT (67-70)
('10. Private Bus Hire & Special Transport', '67. Can I hire a bus for a private journey?', 'Private bus hire enquiries can be submitted through the company contact channels, subject to vehicle availability and operational arrangements.', 67, 1),
('10. Private Bus Hire & Special Transport', '68. Do you provide wedding and event transportation?', 'Enquiries for weddings, special events, group travel and organisational transportation can be submitted to Jayathissa Lanka Express.', 68, 1),
('10. Private Bus Hire & Special Transport', '69. Can I request a quotation for a private trip?', 'Yes. Provide the travel date, pickup point, destination, estimated passenger count and required vehicle type.', 69, 1),
('10. Private Bus Hire & Special Transport', '70. Do you offer van and car hire?', 'Vehicle hire enquiries may be submitted for available transportation options. Availability and service conditions must be confirmed directly.', 70, 1),

-- 11. UPCOMING DEHIATTAKANDIYA – COLOMBO LUXURY AC SERVICE (71-75)
('11. Upcoming Dehiattakandiya – Colombo Luxury AC Service', '71. Is a luxury air-conditioned Colombo bus service planned?', 'Yes. Jayathissa Lanka is planning a premium luxury air-conditioned coach service connecting Dehiattakandiya and Colombo.', 71, 1),
('11. Upcoming Dehiattakandiya – Colombo Luxury AC Service', '72. When will the Colombo service begin?', 'The official commencement date will be announced through the company''s official communication channels.', 72, 1),
('11. Upcoming Dehiattakandiya – Colombo Luxury AC Service', '73. Will passengers be able to book seats online?', 'Online seat reservations are planned through JCC.LK once the service becomes operational and reservations are officially opened.', 73, 1),
('11. Upcoming Dehiattakandiya – Colombo Luxury AC Service', '74. Will the new service have luggage facilities?', 'The luggage arrangements, capacity, applicable conditions and any baggage charges will be published with the official service information.', 74, 1),
('11. Upcoming Dehiattakandiya – Colombo Luxury AC Service', '75. Where can I find Colombo service fares and timetables?', 'Official route details, departure times, intermediate stops, ticket fares and booking information will be published after the service is officially announced.', 75, 1),

-- 12. CUSTOMER SUPPORT & COMPLAINTS (76-81)
('12. Customer Support & Complaints', '76. What is the bus contact number?', 'For bus reservations, route enquiries, timetable information, luggage enquiries and transport-related assistance:\n078 39 700 39', 76, 1),
('12. Customer Support & Complaints', '77. How can I report a complaint?', 'Contact the company with your booking reference, journey date, vehicle registration number, route and a clear description of the issue.', 77, 1),
('12. Customer Support & Complaints', '78. How can I report driver or conductor-related concerns?', 'Submit the vehicle registration number, journey date, approximate time and details of the incident through the company''s official support channels.', 78, 1),
('12. Customer Support & Complaints', '79. How can I enquire about a lost luggage ticket?', 'Contact the company and provide your journey details and any available baggage identification information.', 79, 1),
('12. Customer Support & Complaints', '80. How can I provide feedback?', 'Passengers can submit suggestions, compliments and complaints through the website or the official transport contact number.', 80, 1),
('12. Customer Support & Complaints', '81. Where can I find service announcements?', 'Visit www.jcc.lk for the latest published timetable information, route updates, fare announcements and new service introductions.', 81, 1),

-- 13. IMPORTANT PASSENGER TERMS & CONDITIONS (82-87)
('13. Important Passenger Terms & Conditions', '82. Are bus reservations subject to seat availability?', 'Yes. All reservations are subject to available seats and successful confirmation by the booking system.', 82, 1),
('13. Important Passenger Terms & Conditions', '83. Can routes and schedules change?', 'Routes, departure times and service arrangements may be updated in accordance with applicable permits, regulations and operational requirements.', 83, 1),
('13. Important Passenger Terms & Conditions', '84. Are all passengers subject to Sri Lankan transport laws?', 'Yes. Passengers, operators and transport personnel must comply with applicable Sri Lankan road transport laws, regulations and safety requirements.', 84, 1),
('13. Important Passenger Terms & Conditions', '85. Are luggage facilities guaranteed for every passenger?', 'No. Luggage acceptance depends on the vehicle''s available storage capacity, safe loading requirements and applicable baggage conditions.', 85, 1),
('13. Important Passenger Terms & Conditions', '86. Can the company refuse unsafe or prohibited baggage?', 'Items that are prohibited, dangerous, illegal or unsuitable for safe transportation may be refused in accordance with applicable laws and conditions.', 86, 1),
('13. Important Passenger Terms & Conditions', '87. Where can I find the full terms and conditions?', 'Refer to the Terms & Conditions, Privacy Policy, Passenger Conditions, Baggage Policy, Cancellation Policy and Refund Policy published on www.jcc.lk.', 87, 1);
